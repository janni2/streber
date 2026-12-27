#!/usr/bin/env python3
"""Checks that pages don't need many more database queries when there are more projects, people and tasks.

usage: STREBER_PASSWORD=... python tests/queries_test.py [http://127.0.0.1:8080]
"""
import os, re, sys, uuid
import security_test, smoke
from security_test import check
from smoke import first_id, login, request, submit

NEW = 6


def count(page):
    """the number is shown in the footer"""
    return int(re.search(r'\((\d+) queries', request('index.php?go=' + page)[1]).group(1))


def project(name, **values):
    submit('index.php?go=projNew', project_name=name, **values)
    return first_id(request('index.php?go=projList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*' + name)


def main():
    tag = uuid.uuid4().hex[:6]
    login('admin', os.environ['STREBER_PASSWORD'])

    # enough changes to fill the first page
    for i in range(4):
        prj = project('Start%d %s' % (i, tag))
        for j in range(5): submit('index.php?go=taskNew&prj=' + prj, task_name='Task%d%d %s' % (i, j, tag))
    task = first_id(request('index.php?go=projViewTasks&prj=' + prj)[1], r'data-id=["\'](\d+)')

    # how many queries each new project with a client and a person, or each new task, may need
    allowed = {'home': 1, 'projList': 1, 'personList': 0, 'projView&prj=' + prj: 0, 'taskView&tsk=' + task: 0, 'projViewTasks&prj=' + prj: 0}
    for page in allowed: request('index.php?go=' + page)
    before = {page: count(page) for page in allowed}

    for i in range(NEW):
        submit('index.php?go=companyNew', company_name='Client%d %s' % (i, tag))
        client = first_id(request('index.php?go=companyList')[1], r'href=["\'](\d+)["\'][^>]*>[^<]*Client%d %s' % (i, tag))
        new = project('New%d %s' % (i, tag), project_company=client)
        submit('index.php?go=personNew', person_name='Person%d %s' % (i, tag), person_nickname='p%d%s' % (i, tag), assigned_prj=new)
    for page, limit in allowed.items():
        if page.startswith('projViewTasks'):
            for i in range(NEW): submit('index.php?go=taskNew&prj=' + prj, task_name='More%d %s' % (i, tag))
        after = count(page)
        check('%s: %d queries, %d with more data' % (page.split('&')[0], before[page], after), after <= before[page] + limit * NEW + 3)

    for problem, where in smoke.problems.items(): check('%s at %s' % (problem[:260], where), False)
    print('%d failed' % security_test.failed)
    return 1 if security_test.failed else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
