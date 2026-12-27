#!/usr/bin/env python3
"""Fills a new installation with an example project, e.g. to try out streber or to take screenshots.

usage: STREBER_PASSWORD=... DEMO_PASSWORD=... python tests/demo_data.py [http://127.0.0.1:8080]
Creates the people anna (project manager), tom (developer) and carla (client) with the password DEMO_PASSWORD.
"""
import datetime, html, os, re, sys
import smoke
from smoke import first_id, login, request, submit

TODAY = datetime.date.today()
DAYS = ('Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun')
NORMAL, HIGH, URGENT, LOW = '3', '2', '1', '4'
NEW, OPEN, BLOCKED, DONE = '2', '3', '4', '5'
INTERN, CLIENT = '4', '5'
HOUR = 3600


def date(days):
    d = TODAY + datetime.timedelta(days)
    return '%s, %s' % (DAYS[d.weekday()], d.strftime('%d.%m.%Y'))


def link(body, name):
    return first_id(html.unescape(body), r'href=["\'](?:[^"\']*[=/])?(\d+)["\'][^>]*>[^<]*' + re.escape(name))


def find(name):
    return link(request('index.php?go=search&search_query=' + name.replace(' ', '+'))[1], name)


def task(project, name, description='', kind='taskNew', **values):
    submit('index.php?go=%s&prj=%s' % (kind, project), task_name=name, task_description=description,
           **{'task_' + k: v for k, v in values.items()})
    return find(name)


def effort(project, task_id, name, days, start, end):
    midnight = datetime.datetime.combine(TODAY + datetime.timedelta(days), datetime.time())
    seconds = [int((midnight + datetime.timedelta(hours=h)).timestamp()) for h in (start, end)]
    submit('index.php?go=homeTimetracking', description=name, effort_project_id=project, effort_task_id=task_id,
           effort_start_seconds=str(seconds[0]), effort_end_seconds=str(seconds[1]))


def comment(project, task_id, name, text, level=INTERN):
    submit('index.php?go=commentNew&parent_task=%s&prj=%s' % (task_id, project), comment_name=name, comment_description=text, comment_pub_level=level)


def main():
    password = os.environ['DEMO_PASSWORD']
    if not login('admin', os.environ['STREBER_PASSWORD']): sys.exit('login failed')

    people = {}

    def person(nick, name, profile, **values):
        submit('index.php?go=personNew', person_name=name, person_nickname=nick, person_can_login='1', person_profile=profile,
               person_office_email=nick + '@example.test', person_password1=password, person_password2=password, **values)
        people[nick] = link(request('index.php?go=personList')[1], name)

    # clients see the person who created the project, but not the rest of the team
    person('anna', 'Anna Berg', '2')
    if not login('anna', password): sys.exit('could not create people: %s' % smoke.problems)
    submit('index.php?go=companyNew', company_name='Green Leaf Coffee')
    company = link(request('index.php?go=companyList')[1], 'Green Leaf Coffee')
    submit('index.php?go=projNew', project_name='Coffee shop website', project_company=company, project_prio=HIGH,
           project_status_summary='Design approved, shop in progress',
           project_description='New website with an online shop.\n\n== Goals ==\n* Customers can order beans online\n* The team can edit all texts\n* Works well on phones')
    submit('index.php?go=projNew', project_name='Office move', project_prio=LOW, project_status_summary='Looking for a place')
    shop = link(request('index.php?go=projList')[1], 'Coffee shop website')

    login('admin', os.environ['STREBER_PASSWORD'])
    person('tom', 'Tom Lindner', '3', assigned_prj=shop)
    person('carla', 'Carla Moreno', '6', assigned_prj=shop)

    login('anna', password)
    launch = task(shop, 'Launch of the shop', 'Everything customers need for their first order.', 'taskNewMilestone', planned_end_date=date(21), pub_level=CLIENT)
    beta = task(shop, 'Beta for friends', 'A first version to collect feedback.', 'taskNewMilestone', planned_end_date=date(7), pub_level=CLIENT)
    cart = task(shop, 'Shopping cart', 'Customers collect products before they pay.\n\n== Done if ==\n* The number of items can be changed\n* The cart is kept for a week\n* Shipping costs are shown before the checkout',
                for_milestone=beta, prio=HIGH, assign_to_0=people['tom'], status=OPEN, estimated=str(20 * HOUR), pub_level=CLIENT)
    products = task(shop, 'Product pages', 'One page for each kind of coffee with photo, taste and price.', for_milestone=beta, assign_to_0=people['tom'], status=DONE, estimated=str(10 * HOUR), pub_level=CLIENT)
    task(shop, 'Payment by invoice', 'Ask the bank which data is needed.', for_milestone=launch, prio=URGENT, assign_to_0=people['anna'], status=BLOCKED, estimated=str(4 * HOUR))
    task(shop, 'Newsletter sign-up', '', for_milestone=launch, prio=LOW, status=NEW, estimated=str(2 * HOUR), pub_level=CLIENT)
    photos = task(shop, 'Photos of the roastery', 'Five photos are enough for the start.', for_milestone=beta, assign_to_0=people['carla'], status=OPEN, pub_level=CLIENT)
    task(shop, 'Price has too many digits', 'The price of the espresso is shown as 8.9000.', 'taskNewBug', for_milestone=beta, prio=HIGH, assign_to_0=people['tom'], status=NEW)
    task(shop, 'Style guide', '== Colors ==\n* Dark green for buttons\n* Cream as background\n\n== Texts ==\nShort sentences, and we say "you".', 'taskNewDocu', pub_level=CLIENT)

    login('tom', password)
    effort(shop, products, 'Template for products', -4, 9, 12.5)
    effort(shop, products, 'Taste profiles', -4, 13.5, 16)
    effort(shop, products, 'Import of the price list', -3, 10, 15)
    effort(shop, cart, 'Cart with sessions', -2, 9.25, 13)
    effort(shop, cart, 'Change the number of items', -2, 14, 17)
    effort(shop, cart, 'Shipping costs', -1, 8.5, 12)
    comment(shop, cart, 'Shipping to other countries?', 'The table of the postal service has *four zones*. Do we need all of them for the beta?')
    login('anna', password)
    effort(shop, cart, 'Call about shipping', -1, 14, 14.5)
    comment(shop, cart, 'Only one zone', 'Let us start with domestic orders and add the other zones for the launch.', CLIENT)
    submit('index.php?go=taskView&tsk=' + photos, comment_name='Until Friday?', comment_description='Can you send the photos until Friday?', comment_pub_level=CLIENT, request_feedback='carla')
    login('carla', password)
    task(shop, 'Gift cards', 'Many guests ask for them before the holidays.')

    for problem, where in smoke.problems.items(): print('- %s\n      at %s' % (problem[:260], where))
    print('project %s, task %s, client %s' % (shop, cart, people['carla']))
    return 1 if smoke.problems else 0


if __name__ == '__main__':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    sys.exit(main())
