#!/usr/bin/env python3
"""Manually save a one-project scoped Supabase PAT to macOS Keychain.
No network calls, exports, database operations or production changes.
"""
import argparse
import ctypes
import getpass
import re
import sys

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--replace', action='store_true', help='Replace only the dedicated PROD02 reader entry after explicit confirmation.')
args = parser.parse_args()
if not sys.stdin.isatty():
    raise SystemExit('Ejecuta este script en Terminal para introducir el token sin mostrarlo.')
service = b'AREVANTES.PROD02.SOURCE.READER'
account = b'jwwuccgmlznebwevnxhi'
value = getpass.getpass('Token scoped de Supabase (empieza por sbp_fc; entrada oculta): ').strip()
if not re.fullmatch(r'sbp_fc[A-Za-z0-9_-]{10,}', value):
    raise SystemExit('No tiene el formato esperado de un scoped PAT de Supabase. No se ha guardado ni cambiado nada. Usa Access Tokens, no una contraseña o API key.')
token = value.encode()
security = ctypes.CDLL('/System/Library/Frameworks/Security.framework/Security')
security.SecKeychainAddGenericPassword.argtypes = [ctypes.c_void_p, ctypes.c_uint32, ctypes.c_char_p, ctypes.c_uint32, ctypes.c_char_p, ctypes.c_uint32, ctypes.c_void_p, ctypes.c_void_p]
security.SecKeychainAddGenericPassword.restype = ctypes.c_int32
security.SecKeychainFindGenericPassword.argtypes = [ctypes.c_void_p, ctypes.c_uint32, ctypes.c_char_p, ctypes.c_uint32, ctypes.c_char_p, ctypes.c_void_p, ctypes.c_void_p, ctypes.POINTER(ctypes.c_void_p)]
security.SecKeychainFindGenericPassword.restype = ctypes.c_int32
security.SecKeychainItemModifyAttributesAndData.argtypes = [ctypes.c_void_p, ctypes.c_void_p, ctypes.c_uint32, ctypes.c_void_p]
security.SecKeychainItemModifyAttributesAndData.restype = ctypes.c_int32
cf = ctypes.CDLL('/System/Library/Frameworks/CoreFoundation.framework/CoreFoundation')
cf.CFRelease.argtypes = [ctypes.c_void_p]
buffer = ctypes.create_string_buffer(token)
try:
    if args.replace:
        item = ctypes.c_void_p()
        status = security.SecKeychainFindGenericPassword(None, len(service), service, len(account), account, None, None, ctypes.byref(item))
        if status != 0:
            raise SystemExit('No se encontró la entrada específica para sustituir. Código macOS: ' + str(status))
        try:
            if input('¿Sustituir únicamente AREVANTES.PROD02.SOURCE.READER? Escribe SI: ').strip() != 'SI':
                raise SystemExit('Cancelado. Entrada anterior intacta.')
            status = security.SecKeychainItemModifyAttributesAndData(item, None, len(token), buffer)
        finally:
            cf.CFRelease(item)
    else:
        status = security.SecKeychainAddGenericPassword(None, len(service), service, len(account), account, len(token), buffer, None)
finally:
    ctypes.memset(buffer, 0, len(buffer))
if status == -25299:
    raise SystemExit('La entrada ya existe y se ha conservado. Usa --replace para sustituir solo esta entrada.')
if status != 0:
    raise SystemExit('No se ha podido guardar. Código macOS: ' + str(status))
print('Token guardado en el llavero. Su autenticación y permisos se comprobarán antes de extraer; guardar no los acredita.')
