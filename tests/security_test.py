#!/usr/bin/env python3
"""Tries known attacks against a running development installation.

usage: STREBER_PASSWORD=... python tests/security_test.py [http://127.0.0.1:8080]
"""
import html, os, re, sys, urllib.parse, urllib.request, uuid
import smoke
from smoke import Forms, first_id, jar, login, request, submit

failed = 0


def check(name, ok):
    global failed
    failed += not ok
    print(('ok    ' if ok else 'FAILED') + ' ' + name)


def post(headers=None, **values):
    before = dict(smoke.problems)
    _, body = request('index.php', urllib.parse.urlencode(values).encode(), headers, 'post ' + values.get('go', ''))
    refused = 'HTTP 403' in smoke.problems and 'HTTP 403' not in before
    smoke.problems.pop('HTTP 403', None)
    return refused, body


def user():
    match = re.search(r"class='name'[^>]*>([^<]*)<", request('index.php?go=home')[1])
    return match and html.unescape(match.group(1))


def token():
    return re.search(r'name="csrf_token" value="(\w+)"', request('index.php?go=home')[1]).group(1)


def session():
    return next(c for c in jar if c.name == 'NORD_UID')


def main():
    admin_password, password, tag = os.environ['STREBER_PASSWORD'], uuid.uuid4().hex, uuid.uuid4().hex[:6]
    name = 'pat' + tag

    # special characters in values of queries
    for attack in ("admin' OR '1'='1", "admin'--", 'ad!min', 'admin\\'):
        jar.clear(); submit('index.php?go=loginForm', login_name=attack, login_password=admin_password)
        check('no login as %s' % attack, user() is None)

    # login and cookie
    login('admin', admin_password)
    check('login', user() == 'admin')
    cookie = session()
    check('cookie is HttpOnly and SameSite', cookie.has_nonstandard_attr('HttpOnly') and cookie.get_nonstandard_attr('SameSite') == 'Lax')
    check('wrong password is refused', login('admin', 'wrong') is None)
    jar.clear(); post(go='loginFormSubmit', login_name='admin', login_password_md5='0' * 32)
    check('hash is no password', user() is None)
    jar.clear(); body = request('index.php?go=home&NORD_UID=' + cookie.value)[1]
    check('cookie is not accepted as parameter', "class='name'" not in body)
    for bad in ('-', '%27', '0'):
        jar.clear()
        with urllib.request.urlopen(urllib.request.Request(smoke.BASE + 'index.php?go=home', headers={'Cookie': 'NORD_UID=' + bad})) as r:
            check('cookie "%s" is refused' % bad, "class='name'" not in r.read().decode())
        check('mail token "%s" is refused' % bad, "class='name'" not in request('index.php?go=activateAccount&tuid=' + bad)[1])

    # items to work with
    login('admin', admin_password)
    smoke.create_items(tag, password)
    task = first_id(request('index.php?go=search&search_query=Aufgabe+' + tag)[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Aufgabe ' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Projekt ' + tag)

    # forged requests
    title = lambda: 'Forged' in request('index.php?go=taskView&tsk=' + task)[1]
    save = dict(go='itemSaveField', item=task, field='name', value='Forged', plain='1', chapter='0')
    check('post without token is refused', post(**save)[0] and not title())
    check('post with wrong token is refused', post(csrf_token='0' * 64, **save)[0] and not title())
    good = token()
    check('post of another site is refused', post({'Sec-Fetch-Site': 'cross-site'}, csrf_token=good, **save)[0] and not title())
    check('post of another origin is refused', post({'Origin': 'https://evil.example'}, csrf_token=good, **save)[0] and not title())
    for url in ('index.php?go=tasksDelete&tsk=' + task, 'index.php?go=logout', 'logout', 'index.php?go=globalView&id=logout',
                'index.php?go=globalView&id=submit'):
        request(url); refused = smoke.problems.pop('HTTP 403', None) is not None
        check('link without token has no effect: ' + url.replace(task, 'ID'), (refused or 'submit' in url) and user() == 'admin' and tag in request('index.php?go=taskView&tsk=' + task)[1])
    check('post with token works', not post(csrf_token=good, **save)[0] and title())
    check('ajax header works', not post({'X-CSRF-Token': good}, **dict(save, value='Aufgabe ' + tag))[0] and not title())

    # an ordinary member
    member = login(name, password)
    check('member can login', bool(member))
    home = request('index.php?go=home')[1]; me = re.search(r"class='name' href=\"(\d+)\"", home).group(1); good = token()
    for field in ('password', 'cookie_string', 'identifier', 'user_rights', 'office_email'):
        for person in ('1', me):
            check('can not read %s of person %s' % (field, 'admin' if person == '1' else 'self'),
                  'invalid field' in post(csrf_token=good, go='itemLoadField', item=person, field=field)[1])
    for field in ('user_rights', 'password', 'can_login'):
        body = post(csrf_token=good, go='itemSaveField', item=me, field=field, value='268435455', chapter='0')[1]
        check('can not write own %s' % field, 'Failure' in body)
    body = post(csrf_token=good, go='itemSaveField', item='1', field='description', value='hacked', chapter='0')[1]
    check('can not change other people', 'Failure' in body)
    parser = Forms(); parser.feed(request('index.php?go=personEdit&person=' + me)[1])
    fields = {k: v or '' for k, v in parser.forms[-1]['fields'].items()}
    fields.update(person_user_rights='268435455', person_can_login='1', person_profile='1')
    post(**fields)
    check('can not raise own rights by form', smoke.problems.pop('HTTP 403', 0) == 0 and 'id="tab_people"' in home or 'systemInfo' not in request('index.php?go=home')[1])

    # sorting is stored in a cookie
    login('admin', admin_password)
    from http.cookiejar import Cookie
    for page, block in (('projViewTasks&prj=' + project, 'tasks'), ('projViewFiles&prj=' + project, 'files')):
        cookie_name = 'sort_%s_%s_list' % (page.split('&')[0], block)
        jar.set_cookie(Cookie(0, cookie_name, '(select/**/1/0)', None, False, session().domain, False, False, '/', True, False, None, False, None, None, {}))
        count = len(smoke.problems); request('index.php?go=' + page)
        check('sorting can not inject sql: ' + block, len(smoke.problems) == count)

    # paths of uploaded files
    body = submit('index.php?go=taskView&tsk=' + task, files=('evil.html', b'<script>alert(1)</script>'), go='filesUpload')
    submit('upload', body=body, file_name='path' + tag, file_tmp_filename='../../_settings/db_settings.php', file_tmp_dir='../_settings')
    smoke.problems.clear()
    check('settings still exist', user() == 'admin')
    body = submit('index.php?go=taskView&tsk=' + task, files=('evil.html', b'<script>alert(1)</script>'), go='filesUpload')
    submit('upload', body=body, file_name='page' + tag)
    file = first_id(request('index.php?go=projViewFiles&prj=' + project)[1], r'href=["\'](?:[^"\']*[=/])?(\d+)["\'][^>]*>[^<]*page' + tag)
    with smoke.opener.open(smoke.BASE + 'index.php?go=fileDownloadAsImage&file=' + file) as r:
        check('uploaded html is not shown', r.headers['Content-Disposition'].startswith('attachment') and r.headers['X-Content-Type-Options'] == 'nosniff')

    body = submit('index.php?go=taskView&tsk=' + task, files=('evil.js', b'alert(1)'), go='filesUpload')
    submit('upload', body=body, file_name='script' + tag, file_mimetype='text/javascript') if 'file_mimetype' in body else submit('upload', body=body, file_name='script' + tag)
    file = first_id(request('index.php?go=projViewFiles&prj=' + project)[1], r'href=["\'](?:[^"\']*[=/])?(\d+)["\'][^>]*>[^<]*script' + tag)
    for go in ('fileDownload', 'fileDownloadAsImage'):
        with smoke.opener.open(smoke.BASE + 'index.php?go=%s&file=%s' % (go, file)) as r:
            check('uploaded script can not be executed: ' + go, 'script' not in r.headers['Content-Type'] and "script-src 'self';" in r.headers['Content-Security-Policy'])

    # changing the password ends all sessions
    login(name, password); old = session().value
    submit('index.php?go=personEdit&person=' + me, person_password1=password + 'x', person_password2=password + 'x')
    check('user stays logged in after changing the password', user() is not None and session().value != old)
    session().value = old
    check('former cookie is invalid', user() is None)

    # guessing passwords
    for i in range(10):
        message = post(go='loginFormSubmit', login_name=name, login_password='wrong%d' % i)[1]
    check('failed logins are counted', 'Too many failed logins' not in message)
    check('login is refused after too many failures', login(name.upper(), password + 'x') is None)
    check('other people can still login', login('admin', admin_password) is not None)

    # files which are not for browsers
    for path in ('.git/config', '.env', '.htaccess', '_settings/db_settings.php', '_settings/', '_tmp/errors.log.php', '_files/', 'composer.json',
                 'docker-compose.yml', 'README.md', 'config/conf.inc.php', 'config/customize.inc.php', 'src/db/db.inc.php',
                 'src/std/security.inc.php', 'src/install/create_structure_pgsql_v0.0971.sql', 'src/', 'lang/de.inc.php', 'tests/smoke.py',
                 'vendor/autoload.php', 'themes/modern/theme_config.inc.php', 'install/install.php', '../config/conf.inc.php', '..%2fconfig/conf.inc.php'):
        smoke.problems.clear(); request(path)
        check('not available: ' + path, any(p in smoke.problems for p in ('HTTP 400', 'HTTP 403', 'HTTP 404')))
    for path in ('js/misc.js', 'themes/clean/styles.css'):
        smoke.problems.clear(); request(path)
        check('available: ' + path, not any(p.startswith('HTTP') for p in smoke.problems))

    print('%d failed' % failed)
    return 1 if failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
