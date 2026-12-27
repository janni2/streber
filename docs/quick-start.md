# Quick start

This guide takes you from an empty computer to a project with tasks, booked hours and a client who can look over your
shoulder. It takes about 15 minutes.

1. [Start streber](#1-start-streber)
2. [Add yourself and your team](#2-add-yourself-and-your-team)
3. [Create a project](#3-create-a-project)
4. [Plan with milestones and tasks](#4-plan-with-milestones-and-tasks)
5. [Track your time](#5-track-your-time)
6. [Invite your client](#6-invite-your-client)
7. [Everyday tips](#7-everyday-tips)
8. [Agents and other programs](#8-agents-and-other-programs)

## 1. Start streber

You need [Docker](https://docs.docker.com/get-docker/) and git.

```
git clone https://github.com/janni2/streber.git
cd streber
docker compose up -d --build
```

Open http://localhost:8080. The installer checks the environment and asks for the settings:

![Settings of the installer](images/installer.png)

- **Password (for Database)** is `streber`, unless you set `DB_PASSWORD` in a `.env` file before the first start.
- Choose your own **Streber administrator password**.
- The other values are already correct.

Press **install / upgrade** and log in as `admin`.

> Just looking around? [Fill streber with the example project](#example-project) of this guide.

## 2. Add yourself and your team

The administrator is meant for setting things up. For the daily work, create an account for yourself: **People** >
**New person**.

![Form for a new person](images/person.png)

The **profile** decides what somebody can do:

| Profile | Can |
| --- | --- |
| Project manager | Create projects, plan, manage people and see the efforts of all |
| Developer, Artist, Tester | Work on the tasks of their projects and book efforts |
| Client | See what you publish to clients, comment and suggest tasks |
| Client trusted | Like a client, but also sees what is open to the team |

Choose **Project manager** for yourself, then log out and log in with the new account.

## 3. Create a project

If you work for a client, add their company first: **Companies** > **Company**. Then choose **Projects** and, next to
*New project from*, **scratch**.

![Form for a new project](images/project-new.png)

The project page shows the description, the current milestone and what has changed since your last visit:

![Overview of a project](images/project.png)

**Team members** on the right lists who takes part. The plus adds people who already have an account. When the
administrator creates a new person, **Assigne to project** does the same in one step.

## 4. Plan with milestones and tasks

A milestone is a date with a result, like *Beta for friends*. Create it with **Milestones** > **New milestone**. Tasks are
grouped by milestone, and the list shows how much is left to do:

![List of milestones](images/milestones.png)

The tab **Tasks** is where you will spend most of the time. **Add new** below a milestone creates a task. Select one to read
and discuss it on the right, double click a text to change it, and drag tasks to sort them or to move them to another
milestone.

![Tasks of a project](images/tasks.png)

**Edit** opens the form with everything else, such as priority, estimated time and who should do it. Finished tasks get the
status *done?*. They need approval by the project manager, who sets them to *approved* or *closed*.

Use **New bug** for problems, with fields for the steps to reproduce them, and **New topic** for pages that should last,
like a style guide or meeting notes.

### Wiki format

Descriptions and comments can be formatted:

| Text | Result |
| --- | --- |
| `== Goals ==` | Heading |
| `* Order online` | List |
| `*important*` | **Bold** |
| `#14` | Link to the item with this number |

## 5. Track your time

**Home** > **Time tracking** shows your last two weeks. Drag the blue block to the time you have worked, select project and
task, and submit:

![Time tracking](images/time-tracking.png)

**Book Effort** on the page of a task does the same as a form.

The project manager finds all hours in the tab **Efforts** of the project. Select efforts to change their status, e.g. to
*balanced* once they are paid, or use **Export as CSV** for the invoice.

![Efforts of a project](images/efforts.png)

## 6. Invite your client

Create a person with the profile **Client** and assign them to the project. Clients only see what you publish to them,
everything else stays inside the team. Each item lies in a layer:

| Layer | Who sees it |
| --- | --- |
| private | only the author |
| suggested | proposed, waits for the project manager |
| internal | only the project manager |
| open | the team |
| client | the client sees it, too |
| client_edit | the client sees it and can change it |

To publish a task, open it and select *client* at **Layer**. The same way brings it back. Comments have links to move them, and
in lists **Move one layer out** works for all selected tasks. **Seen by** shows the result.

The tab **Who sees what** lists the whole project. Choose a person at **View as** to see only what they see:

![Who sees what in a project](images/visibility.png)

This is the project of the pictures above, as seen by the client:

![The same project seen by a client](images/client.png)

The bug, the payment task, the internal comment and the booked hours are missing, and there is no hint that Tom is part of
the team.

- Clients see the person who created the project. To show them other people, select these in **Team members**, choose the
  pencil and set **Publish to** to *client*. Published comments of people they can't see
  are shown without a name below their own tasks, and stay hidden everywhere else.
- Everything clients write, like tasks and comments, is *suggested*. The project manager accepts it,
  so the team sees it, or rejects it with a reason.
- Look at **Who sees what** > **View as** before you invite the client.
- If a task is assigned to somebody who can't see it, its page shows a warning.

## 7. Everyday tips

- **Home** starts with **Your plan**: questions to you, your tasks by date and priority, and what is blocked. Project
  managers also find suggestions and completed tasks, and decide with a click: *Accept* or *Reject*, *Approve* or
  *Send back*. Rejecting needs a reason, and whoever is concerned finds it in the own plan. The changes of others follow below.

  ![Your plan](images/plan.png)
- To ask somebody, write a comment below a task and enter their nickname at **Request feedback**. The task stays in their
  plan until they have answered. If you ask a client, publish the comment to *client*.
- **Home** > **Your Tasks** collects your tasks of all projects.
- Pages and buttons which somebody can't use are not shown to them, e.g. clients don't book efforts.
- The search field in the header finds tasks, people, projects and comments.
- Each person can choose language, theme and time zone with **Edit your Profile**.
- Streber also works on your phone:

<img src="images/phone.png" width="260" alt="Tasks on a phone">

## 8. Agents and other programs

A person can also be a program, e.g. an AI agent. Create a person with the profile **Agent** and add it to a project. It reads
what the team reads, but can't edit anything: tasks it creates are suggestions, which the project manager accepts or rejects.

To let the program in, open the person, choose **Access tokens** and create one. The token is shown once. It is not a
password: it opens only pages made for programs, and can be revoked at any time.

```
curl -H "Authorization: Bearer streber_..." "http://localhost:8080/index.php?go=apiPlan"
```

This returns the plan of the person as JSON.

There are profiles for different jobs:

| Profile | Sees | Can |
| --- | --- | --- |
| Agent | everything from *open* on | suggest |
| Agent: Developer | only tasks which are assigned to it | suggest, and report its tasks as done |
| Agent: Planner | everything the project manager sees | create tasks for the team, assign them, comment, accept or reject suggestions |
| Agent: User | what the client sees | suggest what is missing or confusing |

The project manager approves what is reported as done, or sends it back with a reason. When ten suggestions of an agent wait for
a decision, it can't add more to the project (`MAX_OPEN_SUGGESTIONS` in `config/customize.inc.php`).

The **Agent: Planner** is the only one that does more than suggest. Set the role for each project where you want this. These stay with
humans: deleting, everything clients or people from outside get to see, their wishes, and approving what is done. After 50 changes
in a project within 24 hours it has to stop until later (`MAX_PLANNER_CHANGES`). Let it only use a
token and don't give its password to anybody: on the pages it could edit everything the project manager can edit, except what is private.

People from outside can work the same way with the profile **External**: they see only the tasks which are assigned to them, with
comments, files and the milestone. They can attach files to them, e.g. photos, which the project manager accepts like other
suggestions.

### Connect an AI agent

Streber is an [MCP](https://modelcontextprotocol.io) server at the address `/mcp`. There is nothing to install, the AI client needs
only the address and the token. Many clients have a configuration like this:

```json
{
  "mcpServers": {
    "streber": {
      "type": "http",
      "url": "http://localhost:8080/mcp",
      "headers": { "Authorization": "Bearer streber_..." }
    }
  }
}
```

With Claude Code:

```
claude mcp add --transport http streber http://localhost:8080/mcp --header "Authorization: Bearer streber_..."
```

If your web server does not support the `.htaccess`, use `/index.php?go=mcp`.

The agent can then read its plan, projects and tasks, search, suggest tasks and write comments. Except for the planner, all it writes is *suggested*
and appears in the plan of the project manager. Some hints:

- The configuration contains the token, so don't commit it.
- Use https if streber is not on the same computer, otherwise others can read the token on the way.
- The agent sends what it reads to the company which runs the AI. Give it only projects where this is fine.

## Example project

To try everything with the project of this guide, fill a **new and empty** installation. This needs Python 3.9 or newer. The
first password is the one of your administrator, the second one is new and used for `anna` (project manager), `tom`
(developer) and `carla` (client):

```
STREBER_PASSWORD=... DEMO_PASSWORD=... python tests/demo_data.py http://localhost:8080
```

In PowerShell:

```powershell
$env:STREBER_PASSWORD='...'; $env:DEMO_PASSWORD='...'; python tests/demo_data.py http://localhost:8080
```

## Next steps

- To run streber on a server, read [Security](../README.md#security) first.
- `docker compose down` stops streber and keeps the data, `docker compose up -d` starts it again.
- Settings are changed in `config/customize.inc.php`.
