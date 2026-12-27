#!/usr/bin/env python3
"""Checks access tokens: who can create them, what they open, and that they stop working. Also what the profile Agent may do.

usage: STREBER_PASSWORD=... python tests/token_test.py [http://127.0.0.1:8080]
"""
import json, os, re, sys, urllib.error, urllib.request, uuid
import security_test, smoke
from levels_test import CLIENT, INTERNAL, OPEN, SUGGESTED, become, newest, send, start_session, token
from plan_test import links, page
from security_test import check, post
from smoke import first_id, request, submit
from visibility_test import level


def api(go, access_token=None, data=None, **headers):
    """a program: no cookies. returns status, json or text, headers"""
    if access_token is not None: headers['Authorization'] = 'Bearer ' + access_token
    opener = urllib.request.build_opener()
    try: r = opener.open(urllib.request.Request(smoke.BASE + 'index.php?go=' + go, data, headers))
    except urllib.error.HTTPError as e: r = e
    body = r.read().decode()
    try: body = json.loads(body)
    except ValueError: pass
    return r.status, body, r.headers


def create(name, person, title='Test', days='90'):
    become(name)
    body = send('personAccessTokens&person=' + person, 'token_name', token_name=title, token_days=days) or ''
    return (re.findall(r'streber_[0-9a-f]{44}', body) or [None])[0]


def main():
    password, tag = uuid.uuid4().hex, uuid.uuid4().hex[:6]
    start_session('admin', 'admin', os.environ['STREBER_PASSWORD'])
    submit('index.php?go=projNew', project_name='Offen' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Offen' + tag)
    people = {}
    for name, profile in (('agent', '10'), ('pm', '2'), ('dev', '3')):
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
        people[name] = first_id(request('index.php?go=personList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (name, tag))
    for name in people: start_session(name, name + tag, password)

    # what the profile can do
    def task(name, title, **values):
        become(name); send('taskNew&prj=' + project, 'task_name', task_name='%s %s' % (title, tag), **{'task_' + k: v for k, v in values.items()})
        become('admin')
        return first_id(request('index.php?go=search&search_query=%s+%s' % (title, tag))[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (title, tag))

    work = task('pm', 'Arbeit', assign_to_0=people['agent'], pub_level=OPEN)
    secret = task('pm', 'Intern', pub_level=INTERNAL, assign_to_0=people['agent'])
    check('the agent reads what the team reads', 'Arbeit ' + tag in page('agent', 'taskView&tsk=' + work))
    check('but nothing internal', 'Intern ' + tag not in page('agent', 'taskView&tsk=' + secret))
    idea = task('agent', 'Idee', pub_level=CLIENT)
    check('what it creates is a suggestion', level('task', idea) == SUGGESTED)
    become('agent'); post(csrf_token=token(), go='itemSaveField', item=work, field='name', value='Kaputt', plain='1', chapter='0')
    check('it can not edit tasks', 'Arbeit ' + tag in page('admin', 'taskView&tsk=' + work))
    become('agent'); post(csrf_token=token(), go='tasksDelete', tsk=work)
    check('it can not delete tasks', '(deleted' not in page('admin', 'taskView&tsk=' + work))
    check('pm decides about the suggestion', 'Accept' in links('pm', 'taskView&tsk=' + idea))

    # who can create tokens
    good = create('admin', people['agent'])
    check('admin creates a token for the agent', good)
    if not good: print('1 failed'); return 1
    check('people create their own', create('dev', people['dev']))
    for name, other in (('dev', 'agent'), ('pm', 'agent'), ('dev', 'pm'), ('agent', 'agent')):
        check('%s can not create one for %s' % (name, other), create(name, people[other]) is None)
        become(name)
        post(csrf_token=token(), go='accessTokenCreateSubmit', person=people[other], token_name='Forged', token_days='90')
    check('nor with a forged form', 'Forged' not in page('admin', 'personAccessTokens&person=' + people['agent']) + page('admin', 'personAccessTokens&person=' + people['pm']))
    listed = page('admin', 'personAccessTokens&person=' + people['agent'])
    check('it is not shown again', good not in listed and good[20:] not in listed)
    check('a name is escaped', create('admin', people['agent'], '<b>x</b>') and '<b>x</b>' not in page('admin', 'personAccessTokens&person=' + people['agent']))
    check('a name is needed', create('admin', people['agent'], ' ') is None)

    # what a token opens
    status, body, headers = api('apiPlan', good)
    check('the token opens the plan %s' % body, status == 200 and [(e['todo'], e['type'], e['name']) for e in body['plan']] == [('task', 'task', 'Arbeit ' + tag)])
    check('as this person', body['person'] == 'agent ' + tag)
    check('without cookie and cache', not headers.get('Set-Cookie') and headers['Cache-Control'] == 'no-store')
    for go in ('home', 'taskView&tsk=' + work, 'personAccessTokens&person=' + people['agent'], 'tasksDelete&tsk=' + work, 'logout', 'globalView&id=apiPlan', 'nothing', ''):
        status, body, headers = api(go, good)
        check('the token does not open "%s"' % go.split('&')[0], status == 403 and isinstance(body, dict) and not headers.get('Set-Cookie'))
    status, body, _ = api('home', good, ('go=accessTokenCreateSubmit&token_name=x&token_days=0&person=' + people['agent']).encode())
    check('it can not create another one', status == 403)
    for bad in ('', 'x', good[:-1], good[:-1] + ('0' if good[-1] != '0' else '1'), good.upper(), good + "'", "streber_' OR 1=1 --", 'streber_' + '0' * 44):
        check('"%s..." is refused' % bad[:14], api('apiPlan', bad)[0] == 401)
    check('no token is refused', api('apiPlan')[0] == 401 and api('apiPlan&access_token=' + good)[0] == 401)
    become('agent')
    cookie = next(c for c in smoke.jar if c.name == 'NORD_UID').value
    check('a login cookie is not enough', api('apiPlan', Cookie='NORD_UID=' + cookie)[0] == 401)
    check('a wrong token does not fall back to the cookie', api('apiPlan', 'x', Cookie='NORD_UID=' + cookie)[0] == 401)

    # stop
    check('the list shows the use', page('admin', 'personAccessTokens&person=' + people['agent']).count('never') == 1)
    become('dev'); post(csrf_token=token(), go='accessTokenRevoke', person=people['agent'], token=good[8:20])
    check('others can not revoke it', api('apiPlan', good)[0] == 200)
    become('dev'); post(csrf_token=token(), go='accessTokenRevoke', person=people['dev'], token=good[8:20])
    check('nor through their own page', api('apiPlan', good)[0] == 200)
    second = create('admin', people['agent'], 'Zweites', '0')
    become('admin'); post(csrf_token=token(), go='accessTokenRevoke', person=people['agent'], token=good[8:20])
    check('a revoked token is refused', api('apiPlan', good)[0] == 401)
    check('others still work', api('apiPlan', second)[0] == 200)
    become('admin')
    fields = dict(right_268435456='1'); send('personEditRights&person=' + people['agent'], 'person', person_can_login='', **fields)
    check('disabling the account stops all tokens', api('apiPlan', second)[0] == 401)

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), 'invalid task-id' in problem)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
