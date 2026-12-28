#!/usr/bin/env python3
"""Checks the costs of a project, which are calculated from efforts and salaries.

Needs an installation with STREBER_COSTS=1.

usage: STREBER_PASSWORD=... python tests/costs_test.py [http://127.0.0.1:8080]
"""
import html, os, re, sys, uuid
import smoke
from rights_test import DEVELOPER, find
from security_test import check, post, token
from smoke import first_id, login, request, submit
import security_test


def rows(project, block):
    """cells of a list, by the text of their first one"""
    body = request('index.php?go=projViewEffortCalculations&prj=' + project)[1]
    table = re.search(r"id='?%s_long'?.*?</table>|id=['\"]?%s['\"]?.*?</table>" % (block, block), body, re.S)
    result = {}
    for row in re.findall(r'<tr.*?(?=<tr|</table>)', table.group(0) if table else '', re.S):
        cells = [html.unescape(re.sub(r'<[^>]+>', '', c)).strip() for c in re.findall(r'<td[^>]*>(.*?)</td>', row, re.S)]
        if cells: result[cells[0]] = cells[1:]
    return result


def main():
    admin_password, password, tag = os.environ['STREBER_PASSWORD'], uuid.uuid4().hex, uuid.uuid4().hex[:6]
    login('admin', admin_password)
    submit('index.php?go=projNew', project_name='Kosten ' + tag)
    project = first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Kosten ' + tag)
    if 'person_salary_per_hour' not in request('index.php?go=personNew')[1]:
        print('FAILED the installation needs STREBER_COSTS=1')
        return 1
    for name, salary in (('anna', '10'), ('bert', '20')):
        submit('index.php?go=personNew', person_name='%s %s' % (name, tag), person_nickname=name + tag, person_can_login='1', person_profile=DEVELOPER,
               person_office_email='pat@example.test', person_password1=password, person_password2=password, person_salary_per_hour=salary, assigned_prj=project)
    tasks = {}
    for name, calculation in (('Erste', '100'), ('Zweite', '0')):
        submit('index.php?go=taskNew&prj=' + project, task_name='%s %s' % (name, tag), task_calculation=calculation)
        tasks[name] = find(name, tag)

    # both work on the first task, 2 h * 10 + 1 h * 20 = 40, only one on the second, 3 h * 10 = 30
    for name, task, duration in (('anna', 'Erste', '02:00'), ('bert', 'Erste', '01:00'), ('anna', 'Zweite', '03:00')):
        login(name + tag, password)
        submit('index.php?go=effortNew&parent_task=%s&prj=%s' % (tasks[task], project), effort_name='Aufwand ' + tag, effort_time_end_time=duration)
    check('costs are hidden from others', not rows(project, 'effortsprojectcalc'))

    login('admin', admin_password)
    people, by_task, total = (rows(project, 'efforts%scalc' % kind) for kind in ('person', 'task', 'project'))
    for name, expected in (('anna', ['5 h', '50']), ('bert', ['1 h', '20'])):
        found = people.get(name + tag, [''] * 5)      # the list shows nicknames
        check('costs of %s %s' % (name, found), found[1:3] == expected)
    for name, expected in (('Erste', ['3 h', '40', '100', '40%']), ('Zweite', ['3 h', '30', '0', '-'])):
        found = by_task.get('%s %s' % (name, tag), [''] * 5)
        check('costs of task %s %s' % (name, found), found[:4] == expected)
    found = total.get('Kosten ' + tag, [''] * 4)
    check('costs of the project %s' % found, found == ['6 h', '70', '100', '70%'])

    # another salary in this project, and more than calculated: 2 h * 10 + 1 h * 30 = 50
    body = request('index.php?go=projView&prj=' + project)[1]
    member = [m.group(1) for row in re.findall(r'<tr.*?(?=<tr|</table>)', body, re.S) if 'bert ' + tag in row for m in [re.search(r'projectpeople_(\d+)', row)] if m][0]
    submit('index.php?go=projectPersonEdit&projectperson=' + member, projectperson_salary_per_hour='30')
    submit('index.php?go=taskEdit&tsk=' + tasks['Erste'], task_calculation='39,5')
    found = rows(project, 'effortstaskcalc').get('Erste ' + tag, [''] * 4)
    check('costs above the calculation %s' % found, found[1:4] == ['50', '39.5', '100% / 26.6 %'])
    found = rows(project, 'effortsprojectcalc').get('Kosten ' + tag, [''] * 4)
    check('salary of the project is used %s' % found, found[1] == '80')

    # only people who see the costs can change what they are calculated from
    login('anna' + tag, password)
    form = smoke.Forms(); form.feed(request('index.php?go=taskEdit&tsk=' + tasks['Erste'])[1])
    post(**dict({k: v or '' for f in form.forms if 'task_name' in f['fields'] for k, v in f['fields'].items()}, task_calculation='1'))
    me = re.search(r"class='name' href=\"(\d+)\"", request('index.php?go=home')[1]).group(1)
    form = smoke.Forms(); form.feed(request('index.php?go=personEdit&person=' + me)[1])
    post(**dict({k: v or '' for f in form.forms if 'person_name' in f['fields'] for k, v in f['fields'].items()}, person_salary_per_hour='99'))
    history = 'index.php?go=itemViewDiff&date1=2001-01-01 00:00:00&item=' + tasks['Erste']
    body = request('index.php?go=itemLoadField&field=calculation&item=' + tasks['Erste'])[1] + request(history)[1]
    check('members do not see the calculation', 'invalid field' in body and '<h2>calculation</h2>' not in body)
    login('admin', admin_password)
    check('the history shows the calculation to admins', '<h2>calculation</h2>' in request(history)[1])
    found = rows(project, 'effortstaskcalc').get('Erste ' + tag, [''] * 4)
    check('members can not change salary and calculation %s' % found, found[1:3] == ['50', '39.5'])
    submit('index.php?go=taskEdit&tsk=' + tasks['Erste'], task_calculation='0')
    check('a calculation can be removed', rows(project, 'effortstaskcalc')['Erste ' + tag][2] == '0')

    # project managers can revert changes of others, but not those of costs
    submit('index.php?go=personNew', person_name='pm ' + tag, person_nickname='pm' + tag, person_can_login='1', person_profile='2',
           person_office_email='pat@example.test', person_password1=password, person_password2=password, assigned_prj=project)
    submit('index.php?go=taskEdit&tsk=' + tasks['Erste'], task_name='Umbenannt ' + tag)
    login('pm' + tag, password)
    post(csrf_token=token(), go='personRevertChanges', person='1')
    login('admin', admin_password)
    found = rows(project, 'effortstaskcalc')
    check('project managers can revert other changes', 'Erste ' + tag in found)
    check('project managers can not revert the calculation', found.get('Erste ' + tag, [''] * 3)[2] == '0')

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), False)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
