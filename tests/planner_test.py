#!/usr/bin/env python3
"""Checks the profile "Agent: Planner" through the MCP server: what it can plan and decide, and what stays with humans.

usage: STREBER_PASSWORD=... python tests/planner_test.py [http://127.0.0.1:8080]
"""
import os, sys, uuid
import security_test, smoke
from levels_test import CLIENT, INTERNAL, OPEN, SUGGESTED, become, newest, send, start_session
from mcp_test import Client
from plan_test import page, titles
from security_test import check
from smoke import first_id, request, submit
from token_test import api, create
from visibility_test import level

PROFILES = dict(pm='2', dev='3', customer='6', planner='14', worker='11', tester='12', emil='13')


def main():
    password, tag = uuid.uuid4().hex, uuid.uuid4().hex[:6]
    start_session('admin', 'admin', os.environ['STREBER_PASSWORD'])
    for name in ('Plan', 'Fremd'): submit('index.php?go=projNew', project_name=name + tag)
    listed = request('index.php?go=projList')[1]
    project, foreign = [first_id(listed, r'href=["\'](\d+)["\'][^>]*>[^<]*%s%s' % (n, tag)) for n in ('Plan', 'Fremd')]
    people = {}
    for name, profile in PROFILES.items():
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=profile,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
    listed = request('index.php?go=personList')[1]
    for name in PROFILES: people[name] = first_id(listed, r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (name, tag))
    for name in ('pm', 'dev', 'customer'): start_session(name, name + tag, password)

    def task(name, title, go='taskNew', prj=project, **values):
        become(name); send(go + '&prj=' + prj, 'task_name', task_name='%s %s' % (title, tag), **{'task_' + k: v for k, v in values.items()})
        become('admin')
        return first_id(request('index.php?go=search&search_query=%s+%s' % (title, tag))[1], r'href=["\'](\d+)["\'][^>]*>[^<]*%s %s' % (title, tag))

    goal = task('pm', 'Etappe', 'taskNewMilestone', pub_level=OPEN)
    inside, public = task('pm', 'Intern', pub_level=INTERNAL), task('pm', 'Kundig', pub_level=CLIENT)
    wish = task('customer', 'Wunsch')
    tokens = {n: create('admin', people[n]) for n in ('planner', 'worker', 'tester', 'pm')}
    planner, worker, tester, human = [Client(tokens[n]) for n in ('planner', 'worker', 'tester', 'pm')]
    prj, refused = int(project), lambda answer, words: isinstance(answer, str) and words in answer

    # planning
    team = {p['name'].split()[0]: p['can_be_assigned'] for p in planner.call('list_people', project_id=prj)['people']}
    check('people who can be assigned', {n for n, can in team.items() if can} - {'admin'} >= {'dev', 'worker', 'pm'} and not any(team[n] for n in ('customer', 'emil', 'tester')))
    made = planner.call('create_task', project_id=prj, name='Bauen ' + tag, description='fertig, wenn es steht', priority='high', milestone_id=int(goal), person_id=int(people['worker']))
    check('a task with all details', (made['status'], made['priority'], made['milestone'], made['assigned']) == ('new', 'high', 'Etappe ' + tag, ['worker ' + tag]))
    check('the team sees it, the customer does not', level('task', str(made['id'])) == OPEN and 'Bauen ' + tag in page('dev', 'taskView&tsk=%s' % made['id'])
          and 'Bauen ' + tag not in page('customer', 'taskView&tsk=%s' % made['id']))
    check('it is in the plan of the worker', [(p['todo'], p['id']) for p in worker.call('get_my_plan')['plan']] == [('task', made['id'])])
    later = planner.call('create_task', project_id=prj, name='Streichen ' + tag, description='x')
    check('assigning later, twice makes no difference', later['assigned'] == [] and [planner.call('assign_task', task_id=later['id'], person_id=int(people['dev']))['assigned'] for i in 'ab'] == [['dev ' + tag]] * 2)

    # working together
    question = worker.call('add_comment', task_id=made['id'], text='Welche Farbe?')
    check('a question waits for the planner', ('decide', question['id']) in [(p['todo'], p['id']) for p in planner.call('get_my_plan')['plan']])
    check('it accepts it', planner.call('decide_suggestion', item_id=question['id'], decision='accept')['layer'] == 'open')
    check('and answers', planner.call('add_comment', task_id=made['id'], text='Blau')['layer'] == 'open' and 'Blau' in [c['text'] for c in worker.call('get_task', task_id=made['id'])['comments']])
    check('an answer below a public task stays in the team', planner.call('add_comment', task_id=int(public), text='Unter uns')['layer'] == 'open' and 'Unter uns' not in page('customer', 'taskView&tsk=' + public))
    check('below an internal task it is a suggestion', planner.call('add_comment', task_id=int(inside), text='Leise')['layer'] == 'suggested')
    good, bad = [tester.call('suggest_task', project_id=prj, name='%s %s' % (n, tag)) for n in ('Gut', 'Schlecht')]
    check('suggestions of agents', planner.call('decide_suggestion', item_id=good['id'], decision='accept')['layer'] == 'open' and level('task', str(good['id'])) == OPEN)
    check('rejecting needs a reason', refused(planner.call('decide_suggestion', item_id=bad['id'], decision='reject'), 'reason'))
    check('rejected', planner.call('decide_suggestion', item_id=bad['id'], decision='reject', reason='gibt es schon')['decision'] == 'reject'
          and 'gibt es schon' in page('pm', 'taskView&tsk=%s' % bad['id']) and ('rejected', bad['id']) in [(p['todo'], p['id']) for p in tester.call('get_my_plan')['plan']])

    # what stays with humans
    check('the wish of a customer', refused(planner.call('decide_suggestion', item_id=int(wish), decision='accept'), 'human') and ('Decide', 'Wunsch') in titles('pm') and level('task', wish) == SUGGESTED)
    worker.call('report_done', task_id=made['id'])
    check('approving', refused(planner.call('decide_suggestion', item_id=made['id'], decision='accept'), 'human') and ('Approve', 'Bauen') in titles('pm'))
    check('its plan contains nothing it can not do', planner.call('get_my_plan')['plan'] == [])
    for name in ('emil', 'customer', 'tester'):
        check('assigning to ' + name, refused(planner.call('assign_task', task_id=later['id'], person_id=int(people[name])), 'human')
              and refused(planner.call('create_task', project_id=prj, name='Leck ' + tag, description='x', person_id=int(people[name])), 'human'))
    own = planner.call('suggest_task', project_id=prj, name='Eigenes ' + tag)
    check('its own suggestions', refused(planner.call('decide_suggestion', item_id=own['id'], decision='accept'), 'human'))
    check('assigning internal things', refused(planner.call('assign_task', task_id=int(inside), person_id=int(people['worker'])), 'open for the team'))
    check('wrong values', all(isinstance(planner.call(t, **a), str) for t, a in (
        ('create_task', dict(project_id=prj, name=' ', description='x')), ('create_task', dict(project_id=prj, name='Leck ' + tag, description='x', milestone_id=made['id'])),
        ('create_task', dict(project_id=prj, name='Leck ' + tag, description='x', priority='sofort')), ('assign_task', dict(task_id=later['id'], person_id=1 << 30)),
        ('create_task', dict(project_id=int(foreign), name='Leck ' + tag, description='x')), ('list_people', dict(project_id=int(foreign))))))

    # nobody else, not even with more rights
    for name, client in (('worker', worker), ('tester', tester), ('pm', human)):
        check(name + ' can not plan with a token', refused(client.call('create_task', project_id=prj, name='Leck ' + tag, description='x'), 'Agent: Planner') and refused(client.call('list_people', project_id=prj), 'Agent: Planner'))
    check('nor decide', refused(human.call('decide_suggestion', item_id=int(wish), decision='accept'), 'Agent: Planner'))
    check('reading does not change anything', all(api(go + '&prj=%s&tsk=%s&item=%s&name=x&person=%s&decision=accept' % (project, later['id'], wish, people['dev']), tokens['planner'])[0] == 405
          for go in ('apiCreateTask', 'apiAssignTask', 'apiDecide')))
    become('pm'); request('index.php?go=apiCreateTask&prj=%s&name=Leck+%s' % (project, tag))
    check('nor does a browser without token', 'apiCreateTask' in smoke.problems.pop('HTTP 401', ''))
    check('nothing of this has been saved', 'Leck ' + tag not in page('admin', 'projViewTasks&prj=' + project))

    # the brake
    answers = []
    while len(answers) < 60 and not isinstance((answers or [None])[-1], str): answers.append(planner.call('create_task', project_id=prj, name='Viel%d %s' % (len(answers), tag), description='x'))
    check('it has to stop after some time (%d)' % len(answers), 20 < len(answers) < 50 and refused(answers[-1], 'enough'))
    check('with everything', all(refused(a, 'enough') for a in (planner.call('assign_task', task_id=later['id'], person_id=int(people['worker'])), planner.call('add_comment', task_id=later['id'], text='x'))))
    for c in (planner, worker, tester, human): c.close()

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), 'invalid task-id' in problem)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
