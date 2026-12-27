# Direction

A proposal for what streber should become. Nothing here is decided yet.

## What streber is for

Streber was made for freelancers and small teams who work for clients. It keeps tasks, wiki pages, discussions and booked
hours in one place, and lets the client look at the same project. That is still a good reason to use it, so new features
should serve it: **one project, shared by everybody involved, and each of them sees the right part.**

## What it feels like to use it

The strength of streber is encapsulation. People see only what is meant for them, so what they see can be taken literally: it
is their part of the plan. Nobody has to filter, or ask "is this for me?". After logging in, everybody should find the answer
to one question: **what do I do next?**

| Person | Wants to know | Should not have to think about |
| --- | --- | --- |
| Client | What do you need from me? When will it be ready? | Bugs, internal discussions, hours, who does what |
| Developer | What is next, and when is it done? What blocks me? | Negotiations with the client, undecided proposals |
| Project manager | What waits for my decision? What is stuck? | Only private items are hidden, but the decisions come first |
| Agent | Which task is mine, and when is it done? | Everything else, it only distracts and costs |

A clear instruction consists of a task, somebody who does it, a date, a description of when it is done, and the last question
about it. Streber can store all of that already.

### How far it was before the plan

This was the reason for step 2, only the last point is still open. Seen through the eyes of the three people of the example project (`tests/demo_data.py`):

- **The content is encapsulated well.** The client sees 4 of the 6 tasks, and even the number of comments leaves out the
  internal one.
- **The tools are not.** The client gets the same tabs and buttons as everybody: *Efforts*, *Time tracking*, *Versions* and
  *People* are empty or useless for them, and *Edit* next to a task ends with "insufficient rights".
- **The first page is a log, not a plan.** *Recent changes* tells what happened. The one thing which the client has to do,
  sending photos, is the first of seven entries only by chance, and the question "until Friday?" is only visible after opening it.
- **"Your Tasks" is close to a plan**, but it includes finished tasks which wait for somebody else, and doesn't show the date
  of the milestone or open questions. The filter *needs feedback* doesn't help: it lists tasks which others changed last, not
  those where feedback was requested.
- **The borders are visible.** A link to a hidden task ends with "fatal error (invalid task-id)" and asks to report a bug,
  instead of saying that it is not available.

### Where it should go

- **Home starts with "Your plan"**: what waits for you, in the order in which to do it, with date and open question. The
  recent changes follow below.
- **Every role gets its own meaning of "waits for you"**: tasks and questions for everybody, in addition approvals and
  suggestions for the project manager.
- **What somebody can't use is not shown**, neither tabs nor buttons. The structure of the pages stays the same.
- **An empty plan says so**: "Nothing waits for you", and when the next milestone is planned.

Hiding has a price: somebody who misses something can't know that it exists. So the project manager has to see easily who sees
what, and a task assigned to somebody who can't see it needs a warning.

## The onion

This is the most interesting idea in streber. Every item lies in a layer, and every person reaches down to a certain layer:

```
 outside   client_edit   the client can change it
    |      client        the client can see it
    |      open          the team works with it
    |      internal      only the project management
    |      suggested     proposed, waits for a decision
 inside    private       only the author
```

For each person in each project there is one level for each of these: view, edit, create, delete and reduce (move an item
back inside). Profiles are just presets of these levels:

| Profile | Sees from | Creates up to | Edits from |
| --- | --- | --- | --- |
| Project manager | suggested | client_edit | suggested |
| Developer | open | open | open |
| Client | client | suggested | client_edit |
| Client trusted | open | suggested | client_edit |

People always see what they have created themselves.

Two things follow from this:

- **Sharing is moving an item one layer out.** There is no second project for the client and no copy which gets old.
- **Suggesting is built in.** Somebody can take part without being able to change anything: the proposal waits in an inner
  layer until the project manager moves it out.

The onion used to hide behind a field called *Publish to*. Now the layer is shown next to each item, project managers move
things out and back with a click, and **Who sees what** lists the items of a project with everybody who can see them.

## Agents are a role, not a feature

The second property is what is needed for working with AI agents. The simplest case is one agent. It gets an account with the
profile **Agent**, and is added to projects like everybody else:

| Profile | Sees from | Creates up to | Edits from |
| --- | --- | --- | --- |
| Agent | open | suggested | nothing |

It reads what the team reads, and what it writes is a suggestion until a human accepts it. These are the levels of
*Client trusted* without the right to edit, so the model doesn't need to change. A team which trusts its agent gives it more, for one
project, with the settings that already exist. Everything the agent does is listed under its name in the changes and can be
reverted.

A small MCP server connects the agent to streber. It logs in as this person and has no permissions of its own. A first
version needs only a few tools:

| Tool | Does |
| --- | --- |
| `get_my_plan` | The same plan a person sees on the first page |
| `list_projects`, `list_tasks`, `get_task`, `search_tasks` | Read what the role can see |
| `suggest_task` | Creates a task as *suggested* |
| `add_comment` | Comments on a task as *suggested*, or answers a question |
| `report_done` | Sets an assigned task to *done?*, the project manager approves it |
| `list_people`, `create_task`, `assign_task`, `decide_suggestion` | Only for the Planner |

Booking hours, changing a status or publishing something are left out on purpose.

### Several agents with different roles

Encapsulation is as useful for agents as for people. An agent which sees only its own part stays on the subject, needs less
context, and can't pass on what it doesn't know. So instead of one agent which does everything, there can be three with
different views, which work together through streber:

| Profile | Its job | Sees from | Creates up to | Edits from |
| --- | --- | --- | --- | --- |
| Agent: Planner | Turns goals into tasks, assigns them, decides about suggestions | suggested | open | suggested |
| Agent: User | Tries the result and reports what is missing or confusing | client | suggested | nothing |
| Agent: Developer | Does the tasks which are assigned to it | *assigned to it* | suggested | nothing, but may set its own tasks to *done?* |

They don't talk to each other directly. Everything is a task, a comment or a status:

```
 human       writes the goal and the milestone
 Planner     creates tasks with "done if", assigns them to the Developer
 Developer   asks in a comment, or does the task and sets it to "done?"
 Planner     answers
 human       checks the result against "done if"
 User        tries the milestone, suggests bugs and wishes
 Planner     turns the suggestions into tasks, or rejects them with a reason
 human       approves the milestone and decides what the client gets to see
```

This has some advantages over agents in one long chat:

- **The layers decide who hears what.** Suggestions reach only the Planner, so the others are not distracted by
  undecided things. The User judges the result without knowing the excuses of the Developer.
- **Humans can read along and step in** at every point, with the pages they know. Each role can also be taken by a human:
  a human developer with a Planner agent, or the other way round.
- **It survives a restart.** The state is in the project and not in the memory of an agent.

What it needed:

- **Seeing only assigned tasks.** The layers hide by level, not by person: a developer sees everything which is *open*.
  The original authors seem to have had this in mind: a level *assigned* had a name in the code, but nothing used it.
  *Done with the milestone, comments and files. Linked topics have to be assigned as well.*
  A task also needs its milestone and the topics it links to, otherwise the instruction is incomplete.
- **Changing only the status** of assigned tasks, without the right to edit them. *Done, with "Report as done".*
- **A brake.** Agents which answer each other can go on forever. A limit for suggestions and comments per task is enough for a
  start; after that the task waits for a human. *Done, but per project: ten undecided suggestions.*

  *The Planner has its own one: 50 changes per project and day.*

Publishing to the client, deleting, and approving tasks and milestones stay with humans. The Planner also can't decide what a
client wants, and can't assign tasks to people from outside, because this would show them the task.

## Steps

1. **Make the onion reliable.** Apply the levels on every way to save an item, not only when showing it, with tests for each
   profile and layer. Everything else depends on this. *Done, see `tests/levels_test.py`.*
2. **Your plan.** The first page shows what waits for the person, and tabs and buttons without use for them disappear.
   *Done, see `src/std/plan.inc.php` and `tests/plan_test.py`.*
3. **Make the onion visible.** Show the layer of an item in lists and pages, offer "move out" and "move back" where people
   work, and add "view as client" for the project manager. *Done, see `src/std/layers.inc.php` and
   `tests/visibility_test.py`. "View as" is a list of what somebody sees, and not a login as this person: that would also show
   projects the project manager has no access to.*
4. **Decisions in the plan of the project manager.** Suggestions and approvals with accept and reject. It is useful for
   clients today and for agents later. *Done, see `src/pages/decision.inc.php` and `tests/decision_test.py`. A rejection needs
   a reason, which appears in the plan of whoever suggested it.*
5. **Profile Agent and access tokens.** A token belongs to a person, can be revoked and is not a password. *Done, see
   `src/std/access_token.inc.php` and `tests/token_test.py`. A token opens only pages made for programs, the first one is the
   own plan as json.*
6. **MCP server**, first read-only, then with suggestions. *Done, see
   `src/pages/mcp.inc.php` and `tests/mcp_test.py`. It was a separate program at first and is a page of streber now, so nobody has
   to install anything. Whatever is written with a token is a suggestion, even if the person could do
   more.*
7. **Agents with different roles**: the view "only assigned to me", which is useful for people from outside too, then the
   three profiles, tried out with a small real project. *Done, see `src/std/assigned.inc.php`, `src/std/planner.inc.php`,
   `tests/assigned_test.py` and `tests/planner_test.py`. The project with real agents is missing.*

Each step is useful without the following ones.

## Not planned

- Features for big organisations, like hierarchies of departments or resource planning
- An AI inside of streber. Agents come from outside and use the role they are given
- A rewrite. The structure of the user interface stays, and [MODERNIZATION_PLAN.md](../MODERNIZATION_PLAN.md) describes how
  the code can be improved gradually

## Open questions

- In which order should a plan be sorted: by date, by priority, or by hand by the project manager?
- Should clients see estimated times? Today they do.
- The User can't read why the Planner rejected something: the reason is for the team, and showing it to the User would show it to
  clients, too. Is it enough to know that it was rejected?
- Text from clients is read by agents and might contain instructions. As long as agents can only suggest, the damage is
  limited, but they can still repeat things in a comment. Therefore their comments are *suggested*, too. This costs the
  project manager a click for each one. Is it worth it?
- Should *Publish to* be renamed, e.g. to *Visible for*?
