#!/usr/bin/env python3
"""Completes the installer of a fresh installation with the values offered by the form.

usage: DB_PASSWORD=... STREBER_PASSWORD=... python tests/install.py [http://127.0.0.1:8080]
"""
import os, re, sys, urllib.parse
import smoke

page = 'install/install.php'
parser = smoke.Forms(); parser.feed(smoke.request(page)[1])
form = next((f for f in parser.forms if 'db_password' in f['fields']), None)
if not form: sys.exit('no installation form, is streber already installed?')
values = {k: v or '' for k, v in form['fields'].items()}
values.update(db_password=os.environ.get('DB_PASSWORD', 'streber'), user_admin_password=os.environ['STREBER_PASSWORD'])
_, body = smoke.request(page, urllib.parse.urlencode(values).encode())
ok = smoke.login('admin', os.environ['STREBER_PASSWORD'])
if not ok: print(re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', body))[-3000:])
sys.exit(0 if ok else 'installation failed')
