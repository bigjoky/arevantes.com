import copy
import hashlib
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / 'scripts/deployment/staging_guard.py'
spec = importlib.util.spec_from_file_location('guard', SCRIPT)
g = importlib.util.module_from_spec(spec)
spec.loader.exec_module(g)


def fixture():
    a = {k: 'qa-' + k for k in g.FIELDS}
    a.update({k: 'synthetic-only-' + k for k in g.SECRETS})
    a.update({k: False for k in g.OFF})
    a.update(app_env='production', debug=False, mail='log', cache='database', session='database',
             queue='database', db_timezone='UTC', app_timezone='Europe/Madrid', deploy_command='',
             redis_host='', webhook_url='', integration_credentials={}, connection_overrides={},
             secure_cookie=True, http_only_cookie=True, same_site='lax', storage_private=True,
             candidate_digest='synthetic-digest', runtime={'php': '8.5.12', 'node': '24.22.1', 'pg': '18.6'},
             proofs={k: True for k in g.PROOFS})
    a['db_url'] = 'postgresql://qa-db_user:synthetic-only-db_password@qa-db_host/qa-db_name?sslmode=verify-full'
    p = dict(approved=True, allowed={k: a[k] for k in g.FIELDS},
             secret_hashes={k: hashlib.sha256(a[k].encode()).hexdigest() for k in g.SECRETS},
             denied=['production'], denied_secret_hashes=[], candidate_digest=a['candidate_digest'], runtime=a['runtime'])
    return p, a


class GuardTest(unittest.TestCase):
    def test_synthetic_pass(self):
        self.assertEqual(g.check(*fixture()), [])

    def test_identity_and_credential_mutations(self):
        for field in g.FIELDS + g.SECRETS:
            with self.subTest(field=field):
                p, a = fixture()
                a[field] = 'production'
                self.assertTrue(g.check(p, a))

    def test_missing_proofs_and_automations(self):
        for field in g.PROOFS:
            p, a = fixture()
            del a['proofs'][field]
            self.assertTrue(g.check(p, a))
        for field in g.OFF:
            for value in (True, 'false', 0, None):
                p, a = fixture()
                a[field] = value
                self.assertTrue(g.check(p, a))

    def test_overrides_and_urls(self):
        for field, value in [('db_url', 'postgres://secret@production/db'),
                             ('db_url', fixture()[1]['db_url'] + '&host=production'),
                             ('redis_host', 'production'), ('webhook_url', 'https://real.example'),
                             ('integration_credentials', {'api': 'secret'}),
                             ('connection_overrides', {'queue': 'production'}),
                             ('deploy_command', 'php artisan migrate --force'), ('debug', True),
                             ('mail', 'smtp'), ('cache', 'redis'), ('queue', 'redis'),
                             ('runtime', {'php': 'unknown'})]:
            with self.subTest(field=field):
                p, a = fixture()
                a[field] = value
                self.assertTrue(g.check(p, a))

    def test_unapproved_denied_and_context(self):
        p, a = fixture()
        p['approved'] = False
        self.assertTrue(g.check(p, a))
        p, a = fixture()
        p['denied'] = [a['bucket']]
        self.assertTrue(g.check(p, a))
        p, a = fixture()
        p['denied_secret_hashes'] = [p['secret_hashes']['app_key']]
        self.assertTrue(g.check(p, a))
        self.assertIn('cloud.context', g.check(p, a, {'application_id': 'production'}))

    def test_cli_redaction_and_exit_codes(self):
        with tempfile.TemporaryDirectory() as folder:
            d = Path(folder)
            p, a = fixture()
            (d/'p.json').write_text(json.dumps(p))
            (d/'a.json').write_text(json.dumps(a))
            def run():
                return subprocess.run([sys.executable, str(SCRIPT), str(d/'p.json'), str(d/'a.json')], cwd=d, capture_output=True, text=True)
            self.assertEqual(run().returncode, 0)
            (d/'.cloud').mkdir()
            (d/'.cloud/config.json').write_text('{"application_id":"production"}')
            result = run()
            self.assertEqual(result.returncode, 1)
            self.assertNotIn(a['db_password'], result.stdout + result.stderr)
            (d/'a.json').write_text('secret-invalid-json')
            result = run()
            self.assertEqual(result.returncode, 2)
            self.assertNotIn('secret-invalid-json', result.stdout + result.stderr)

    def test_unresolved_template_blocks(self):
        p = json.loads((ROOT/'deployment/staging/policy.template.json').read_text())
        self.assertTrue(g.check(p, fixture()[1]))


if __name__ == '__main__':
    unittest.main()
