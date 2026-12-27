# Direction

A proposal for what streber should become. Nothing here is decided yet.

## What streber is for

Streber was made for freelancers and small teams who work for clients. It keeps tasks, wiki pages, discussions and booked
hours in one place, and lets the client look at the same project. That is still a good reason to use it, so new features
should serve it: **one project, shared by everybody involved, and each of them sees the right part.**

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

Today the onion is hard to discover. It hides behind a field called *Publish to*.

## Agents are a role, not a feature

The second property is what is needed for working with AI agents. An agent gets an account with the profile **Agent**, and is
added to projects like everybody else:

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
| `list_projects`, `list_tasks`, `get_item`, `search` | Read what the role can see |
| `suggest_task` | Creates a task as *suggested* |
| `add_comment` | Comments on a task |

Booking hours, changing a status or publishing something are left out on purpose.

## Steps

1. **Make the onion reliable.** Apply the levels on every way to save an item, not only when showing it, with tests for each
   profile and layer. Everything else depends on this.
2. **Make the onion visible.** Show the layer of an item in lists and pages, offer "move out" and "move back" where people
   work, and add "view as client" for the project manager.
3. **Inbox for suggestions.** One list of everything that waits for a decision, with accept and reject. It is useful for
   clients today and for agents later.
4. **Profile Agent and access tokens.** A token belongs to a person, can be revoked and is not a password.
5. **MCP server**, as a separate small program in this repository, first read-only, then with suggestions.

Each step is useful without the following ones.

## Not planned

- Features for big organisations, like hierarchies of departments or resource planning
- An AI inside of streber. Agents come from outside and use the role they are given
- A rewrite. The structure of the user interface stays, and [MODERNIZATION_PLAN.md](../MODERNIZATION_PLAN.md) describes how
  the code can be improved gradually

## Open questions

- Should agents see *open*, or only a layer of their own? *Open* is simple, but includes everything the team writes.
- Text from clients is read by agents and might contain instructions. As long as agents can only suggest, the damage is
  limited, but they can still repeat things in a comment. Which layer should their comments have?
- Should *Publish to* be renamed, e.g. to *Visible for*?
