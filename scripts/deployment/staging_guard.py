#!/usr/bin/env python3
"""Offline precondition checker. Never provisions, connects, migrates or prints inputs.
Input is a private normalized inventory, NOT a Laravel .env parser or remote attestation.
A PASS must be combined with independent control-plane/permission/runtime evidence.
"""
import argparse
import hashlib
import json
from pathlib import Path
from urllib.parse import urlsplit, unquote, parse_qs

FIELDS = ('app_id', 'environment_id', 'db_cluster', 'db_host', 'db_name', 'db_user',
          'bucket', 'backup_bucket', 'storage_endpoint', 'hostname', 'cookie', 'prefix')
SECRETS = ('app_key', 'db_password', 'storage_key', 'storage_secret', 'backup_key', 'backup_secret')
PROOFS = ('inventory_complete', 'credential_scope_verified', 'network_isolation_verified',
          'private_access_verified', 'db_privileges_verified', 'storage_denial_verified',
          'runtime_revalidated', 'artifact_verified')
OFF = ('scheduler', 'workers_enabled', 'push_to_deploy', 'deploy_hook',
       'webhooks', 'external_apis', 'smtp', 'automatic_jobs')


def check(policy, actual, context=None):
    errors = []
    def require(ok, code):
        if not ok:
            errors.append(code)
    require(policy.get('approved') is True, 'policy.unapproved')
    for field in FIELDS:
        expected = policy.get('allowed', {}).get(field)
        require(isinstance(expected, str) and bool(expected.strip()) and
                actual.get(field) == expected and expected not in policy.get('denied', []),
                'identity.' + field)
    for field in SECRETS:
        value = actual.get(field)
        digest = hashlib.sha256(value.encode()).hexdigest() if isinstance(value, str) else None
        require(bool(value) and digest == policy.get('secret_hashes', {}).get(field) and
                digest not in policy.get('denied_secret_hashes', []), 'credential.' + field)
    require(actual.get('bucket') != actual.get('backup_bucket'), 'storage.shared_backup')
    require(actual.get('storage_key') != actual.get('backup_key'), 'storage.shared_key')
    for field in PROOFS:
        require(actual.get('proofs', {}).get(field) is True, 'proof.' + field)
    for field in OFF:
        require(actual.get(field) is False, 'automation.' + field)
    for field, value in {'app_env': 'production', 'debug': False, 'mail': 'log',
                         'cache': 'database', 'session': 'database', 'queue': 'database',
                         'db_timezone': 'UTC', 'app_timezone': 'Europe/Madrid',
                         'deploy_command': '', 'redis_host': '', 'webhook_url': '',
                         'integration_credentials': {}, 'connection_overrides': {},
                         'secure_cookie': True, 'http_only_cookie': True,
                         'same_site': 'lax', 'storage_private': True}.items():
        require(type(actual.get(field)) is type(value) and actual.get(field) == value,
                'config.' + field)
    require(actual.get('candidate_digest') == policy.get('candidate_digest') and
            bool(policy.get('candidate_digest')), 'candidate.digest')
    require(actual.get('runtime') == policy.get('runtime') and bool(policy.get('runtime')),
            'runtime.mismatch')
    try:
        url = urlsplit(actual.get('db_url', ''))
        params = parse_qs(url.query, strict_parsing=True)
        require(url.scheme in ('postgres', 'postgresql') and
                url.hostname == actual.get('db_host') and url.port in (None, 5432) and
                unquote(url.path[1:]) == actual.get('db_name') and
                unquote(url.username or '') == actual.get('db_user') and
                unquote(url.password or '') == actual.get('db_password') and
                params == {'sslmode': ['verify-full']} and not url.fragment, 'db.url')
        require(urlsplit('https://' + actual.get('hostname', '')).netloc == actual.get('hostname')
                and '/' not in actual.get('hostname', '') and bool(actual.get('hostname')), 'http.hostname')
    except (ValueError, TypeError):
        errors.append('url.invalid')
    if context is not None:
        require(context.get('application_id') == actual.get('app_id') and
                context.get('environment_id') == actual.get('environment_id'), 'cloud.context')
    return sorted(set(errors))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('policy')
    parser.add_argument('inventory')
    args = parser.parse_args()
    try:
        policy = json.loads(Path(args.policy).read_text())
        actual = json.loads(Path(args.inventory).read_text())
        context_path = Path('.cloud/config.json')
        context = json.loads(context_path.read_text()) if context_path.exists() else None
        errors = check(policy, actual, context)
        print(json.dumps({'passed': not errors, 'errors': errors}))
        return int(bool(errors))
    except (OSError, ValueError, TypeError, AttributeError):
        print('{"passed":false,"errors":["input.invalid"]}')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
