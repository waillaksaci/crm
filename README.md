# CRM

![CI](https://github.com/waillaksaci/crm/actions/workflows/ci.yml/badge.svg)

A customer relationship management application for small sales teams, built with Laravel. It tracks companies, the people who work there, incoming leads, and the deals in progress with them — and it tries to tell you what needs attention rather than waiting to be asked.

![Dashboard](docs/screenshots/dashboard-dark.png)

## The problem

Most CRMs are systems of record. You enter data, and later you read it back. The common failure is that nobody keeps it current: deals go quiet, follow-ups get forgotten, and by the time anyone notices, the opportunity is cold.

This one leans toward being a system of action. Alongside the usual records, it continuously surfaces:

- deals with no activity for weeks
- deals closing soon with no next step booked
- leads that were never contacted
- follow-ups that are overdue

That logic isn't a separate module. It reads the same tables everything else does.

## Features

**Sales records** — customers, contacts (with one primary enforced per company), leads, and deals moving through a six-stage pipeline.

**Lead conversion** — one action turns a lead into a customer, a primary contact, and optionally a deal, inside a single locked transaction. The lead survives as history with a link to what it became.

**Pipeline board** — deals grouped by stage with per-stage counts and totals.

**Activity timeline** — notes, calls, emails and meetings attach to customers, leads or deals through a polymorphic relationship. Any activity can carry a due date, which turns it into a follow-up.

**Attention panel** — stale deals, deals closing without a next step, neglected leads, and overdue follow-ups, ranked by urgency with the value at stake.

**Deal health scoring** — each open deal gets a risk rating derived from how long since it was worked, whether a next step exists, how close its expected close date is, and how long it has sat in its current stage.

**CRM health report** — eight data-quality checks (duplicate contacts, unreachable customers, deals with no next action, and so on) producing a weighted score, each with a link to the affected records.

**Bulk actions** — multi-select on list pages with per-record authorization and honest partial reporting: *"Updated 7 deals. 3 were skipped because they are already closed."*

**CSV export** — streamed in batches, so memory stays flat regardless of dataset size.

**Global search** across customers, contacts, leads and deals, with `/` as a shortcut.

**Light and dark themes**, all text pairs meeting WCAG AA contrast.

![Pipeline](docs/screenshots/pipeline-dark.png)

## Tech stack

| | |
|---|---|
| Backend | Laravel 13, PHP 8.4 |
| Frontend | Blade, Tailwind CSS, Alpine.js |
| Database | SQLite (development), MySQL-compatible |
| Auth | Laravel Breeze |
| Testing | PHPUnit, 535 tests |
| CI | GitHub Actions |

Deliberately server-rendered. No SPA, no API layer, no build complexity beyond compiling Tailwind.

## Data model

```
User
 ├── Customer ──┬── Contact   (exactly one primary)
 │              └── Deal      (six pipeline stages)
 └── Lead ──────── converts to → Customer + Contact + Deal

Activity  →  polymorphic: Customer | Lead | Deal

Team  →  has many Users; customers, leads, deals and activities carry its team_id
         (contacts resolve through their customer)
```

**Why leads are their own table rather than a status on Customer.** A lead and a customer look similar but live different lives. Leads carry a source and a qualification state; customers carry billing details and an account owner. Most leads never convert, and you want to archive them without touching the customer table. Conversion is also an event worth recording — one lead becomes three records, and a status flag can't express that. The cost is some duplicated fields, which is a trade I'd make again.

**Why activities are polymorphic.** A salesperson logs calls against people who aren't customers yet. Three nullable foreign keys would mean a migration every time a new entity became loggable, plus columns that are empty on most rows. The cost is real: a database can't enforce referential integrity across a polymorphic key, so cascade deletion is handled by model observers instead.

**Ownership through relationships.** Records are created through `$user->customers()` rather than `Customer::create(...)`, so the owner is structural rather than remembered, and reads go through `visibleTo()` (see Teams). Foreign keys aren't mass-assignable — a record's owner comes from the session, never from a form.

## Setup

Requires PHP 8.4, Composer, and Node 18+.

```bash
git clone https://github.com/waillaksaci/crm.git
cd crm

composer install
npm install && npm run build

cp .env.example .env
php artisan key:generate

touch database/database.sqlite
php artisan migrate --seed

php artisan serve
```

Then sign in at `http://localhost:8000`:

```
demo@crm.test
password
```

The seeder creates 25 customers with contacts, 20 leads, 40-odd deals spread across every pipeline stage, and around 200 activities dated across the past two months — including stale deals and overdue follow-ups, so the attention panel and health report have something real to show.

## Tests

```bash
php artisan test
```

535 tests. The suite is weighted toward the things that would be worst if they broke:

- **Authorization boundaries** — can one user reach another team's records by id, through a form field, in a bulk action, or via search?
- **Business invariants** — exactly one primary contact per customer; a converted lead can't be edited; won deals can't change stage; activities can't outlive their subject.
- **Transaction behaviour** — a failed conversion leaves nothing behind.
- **Performance properties** — the pipeline's query count doesn't scale with deal count; the CSV export's memory doesn't scale with row count.

That last category is unusual and deliberate. A test asserting *"10,000 rows allocate less than twice what 500 rows allocate"* fails by roughly 20× if anyone replaces the streaming export with `->get()`.

![Customer detail](docs/screenshots/customer-detail-dark.png)

## Notable decisions

**A `closed_at` column rather than reading `updated_at`.** "Won this month" originally derived from `updated_at`, which meant fixing a typo in a deal's title moved it into the current month. Deals now stamp a dedicated timestamp when their stage changes.

**PHP backed enums for statuses and stages.** Stage values were string literals in seven files. As enums they're a single source of truth with behaviour attached — `$deal->stage->isClosed()` replaced `in_array($deal->stage, ['won','lost'])` in three places.

**Mass operations bypass model events.** `whereIn(...)->update()` never instantiates a model, so observers don't fire. That meant a bulk stage change wouldn't stamp `stage_changed_at`, and a bulk delete would orphan activities. Both paths now share one definition with the single-record path, with a test asserting they produce identical state.

**Database cascades are invisible to observers.** Deleting a customer removes its deals via a database-level cascade — below Eloquent — so the deal observer never runs and those deals' activities were orphaned. The customer observer now clears them first.

## Meeting notes

**A model proposes; it has no write path.** Pasted call notes are extracted into structured suggestions — a stage change, a revised value, a next step — and each one renders as a form field rather than an update. What reaches the database is only what the user ticked, and it arrives through a FormRequest that validates it as ordinary user input, because by then that is what it is: the suggestion was a default in an editable field, and the value submitted may be nothing like the one proposed. Extraction itself touches no row.

Notes are not always written by the person pasting them — a forwarded email arrives carrying someone else's text, and a hostile note could try to steer the model — but the output still passes through the same validation, the same human review form, and the same re-validating FormRequest, so injection can change what gets proposed and never what gets written.

**The extractor is an interface, and which one answers is a config change.** `MeetingNotesExtractor` has a single method and two implementations: a keyword-matching stub, and one that calls a language model over HTTP. Neither the review step, the form, nor the apply path knows which of them produced a suggestion, and the stub is still the default.

**Applying a next step creates a follow-up activity**, which is why this feature moves anything at all. A dated, incomplete activity is precisely what the health score looks for and what the attention panel complains about the absence of — so accepting one next step lifts a deal's rating and clears its warning, through the same tables everything else reads. No parallel state, no second source of truth.

The apply step is a locked transaction that reports honestly, like the bulk actions: a deal whose stage moved while the suggestions were on screen has that change skipped and says so, rather than overwriting the newer value. Accepted or not, the notes are logged as a meeting activity — they are the record of the call, and the evidence for whatever was changed.

To be clear about what exists: there are two extractors, and the real one has only ever been run against faked responses, never against a live API. What is genuinely exercised is the review-and-apply path — validation, authorization, the staleness check, the audit trail — which is the half that would be tempting to skip.

## Teams

**Ownership and visibility are separate.** `user_id` means owner on customers, leads and deals, and author on activities. `team_id` decides who can see and act on a record. Every user belongs to exactly one team, and registration creates one; a `team_id` in the request is ignored.

**Visibility goes through one scope.** `visibleTo($user)` is the single definition of "what this user can see", and lists, exports, search, the dashboard and the health report all read through it. Contacts have no `team_id` of their own; they resolve visibility through their customer in one subquery. Stamping still goes through `$user->customers()->create()`, so `user_id` is set from the session and `team_id` from a model hook that copies it from the owner (an activity takes its subject's).

**Authorization compares teams, and the invariants hold below the policies.** A policy allows an action when the record's `team_id` matches the user's. A deal's customer and owner must share the deal's team, and an activity's author must share its subject's team. Those rules are enforced in the model layer as well as in the form request, for every write that goes through the Eloquent models, so a controller, console command or service can't write around the form. The seeder, which runs without model events, and the `toBase()` transfers in account deletion and member removal bypass them by design.

**The bell is personal on purpose.** The header bell counts the overdue follow-ups the signed-in user authored. The dashboard card counts the team's. The two can differ, and a teammate's overdue follow-up shows on the card but not in your bell.

**Deleting a member hands their records over.** The `user_id` foreign keys cascade, so deleting a user used to delete everything they owned, including deals on a teammate's customer. Now the customers, leads, deals and authored activities go to the longest-standing remaining member (oldest account, ties by id) in one transaction, and only then is the user deleted. If no remaining member is an owner, the longest-standing remaining member becomes the owner in the same transaction. The transfer uses `toBase()`, so no model events fire and `updated_at` doesn't move. A solo user's deletion removes everything they own and their team. A guard on the user model throws if a user with teammates still owns records, so an Eloquent delete that skips the service fails loudly instead of cascading. The guard covers an Eloquent delete of the user only: the database `user_id` cascades are still in place, so a raw query-builder delete of a user would still destroy their records. That is a known gap, and the foreign keys were left as they are to avoid rebuilding four tables.

**Every member sees the team, and an owner can remove a member.** The members page lists everyone on the team with their name, email, role and the date they joined, longest-standing first, which is the order succession follows. An owner can remove a member, never themselves or another owner; a user on another team gives the same 404 as one who doesn't exist. The member's customers, leads, deals and activities go to that owner and stay on the team, through the same `toBase()` transfer as account deletion, so `updated_at` doesn't move. Invitations they created that are still usable are revoked, because they hold those links. They keep their account, as the owner of a new team of their own. Removal takes the same single range lock on the team's members as account deletion, and the policy is asked about those locked rows, not the copy of the user the request loaded, so an owner demoted a moment earlier is refused.

**A member invites someone with a link.** The invitations page lists the team's invitations, and creating one shows its link once, in the page right after creation and not again. Only the SHA-256 of the token is stored, so the link can't be shown a second time. An invitation lasts seven days by default (`INVITATION_TTL_DAYS`, and never less than one day). Creating them is throttled, ten a minute per user. Revoking one sets a timestamp and keeps the row. Only the invitation's creator or a team owner can revoke it, and one whose creator has left can be revoked only by an owner.

**The link joins the team at registration.** Opening it shows the registration form with the team's name on it. Registering creates the user on the invitation's team, with no new team, in a transaction that locks the invitation row, checks it there, and marks it used. An unknown, used, revoked or expired link all give the same page, with no form, and none of them falls back to creating a solo team.

**The link is a bearer credential.** It isn't tied to an email address, so anyone who holds it can join until it is used, revoked or expired. That is the cost of not sending email.

**The token is in the URL, and I narrowed what I could.** In the URL it appears in browser history and in web-server access logs, and nothing here changes that. After a registration error such as a weak password, the redirect back to the form carries it too, because dropping it would let the person sign up solo by accident. The register page is sent `no-referrer` and `no-store`, and the invitation field is excluded from flashed input. Session payloads are encrypted, because the framework stores the full URL of every GET in the session, which would otherwise leave the token in the sessions table in plain text. `SESSION_ENCRYPT` is no longer read from the environment, and sessions now depend on `APP_KEY`. The inviter also holds the link in their own clipboard and chat.

**The font host.** The register page still loads fonts from `fonts.bunny.net`, which sees the visitor's IP but not the token.

**A SQLite hazard worth recording.** Making a column non-null rebuilds the table: SQLite copies it, drops the original and renames the copy. The drop cascades into every table that references it, which for customers would have deleted contacts and deals. The usual protection is switching foreign keys off around the rebuild, but SQLite silently ignores that inside a transaction, so the migrations refuse to run inside one rather than risk it. The rebuild also drops enum CHECK constraints (`activities.type`, `customers.status`, `deals.stage`, `leads.status`) and SQLite can't add them back later, so each migration restates them.

What exists and what doesn't:

- CI runs the suite, including the team migrations, on SQLite and on MySQL 8. On MySQL it also rolls back and re-applies the seven newest migrations (the five team ones, invitations and the role column) and runs the seeder on a fresh database. Five lock tests check that the real MySQL grammar emits `FOR UPDATE`: contact promotion, revoking an invitation and accepting one each lock their rows inside the transaction; account deletion takes exactly one lock on users, by `team_id`, inside the transaction; and member removal issues exactly one locking query, on users by `team_id`, with only the read of the actor's `team_id` before it. Two things are still unproven: concurrent locking under real contention, since the tests show the lock is requested, not that two requests serialise; and the migrations against a large production database, since CI ran them on empty or small test data.
- There is no cap on outstanding invitations, only a rate limit on creating them.
- An existing account can't join another team. Removal does move an account to a new team, but only after its records have gone to the owner; joining would mean moving the records with it, which is the account-deletion transfer run in reverse.
- An invitation isn't bound to an email address, so whoever holds the link can use it.
- After a member leaves, the activities they authored show the successor as author. After a removal, the activities they wrote show the owner who removed them as author.
- The two contact-based health checks count contacts while their links list customers, so the numbers agree only when each customer has at most one flagged contact.
- Email addresses aren't verified. `User` doesn't implement `MustVerifyEmail`, so no verification mail is sent, and the `verified` middleware on the dashboard has no effect.

## Known limitations

- Teams grow by invitation link (see Teams). There are two roles, owner and member, and they govern team management only: every member can see and act on every record of the team, list the team's members, and list and create invitations. Each team has one owner. Registering alone makes one, joining by invitation makes a member, when an owner deletes their account the longest-standing remaining member takes over, and a removed member becomes the owner of a new team of their own. Promoting members, several owners, and leaving a team without deleting the account don't exist yet.
- A removed member gets no notice.
- Requests already in flight when a removal commits. An edit or delete that is already running can still change one record on the old team, because the policies compare the team of the user the request loaded. A create can land on the old team under the removed member: the owner's team is read in one statement and the row inserted in the next, so a read just before the removal commits and an insert just after puts it there. Customers and leads take the team from that read. Deals and activities read the owner's team again when they are saved and refuse a mismatch, so one saved after the removal commits is refused, but the same window applies to that read.
- No soft deletes. Deletion is permanent.
- Concurrency is protected with row locks. The suite runs on SQLite, which ignores them, and also on MySQL 8 in CI, where the lock tests check the lock is emitted — but nothing tests how it behaves under concurrent load.
- No email or calendar integration.

## Future direction

The nearer-term ideas, roughly in order: a dedicated follow-ups view with today/overdue/upcoming tabs, saved filters, CSV import with duplicate detection, and an audit log of who changed what.

Further out, the interesting version of this product is one that maintains itself — extracting commitments from meeting notes ("I'll send the proposal Tuesday") into dated follow-ups automatically, and flagging accounts waiting on a reply. That needs a language model in the loop, with suggestions reviewed before anything writes to the database — the review-and-apply path for that now exists, and so does the model call; what is still missing is the part that happens without being asked.

## What I learned

I came into this having used a little PHP but no Laravel, and most of what I learned came from getting things wrong first. The lead conversion workflow took the longest to understand — it creates four records, and I didn't really grasp why that needed a transaction until I worked through what the database would look like if the process died halfway through. That one idea, that some operations have to happen completely or not at all, turned out to explain a lot of the rest of the project.

The other thing I didn't expect was how much the tests taught me. Several of the bugs in this repo were found by a test rather than by clicking around — a bulk update quietly resetting a timestamp, a search that leaked results on MySQL but not SQLite, an export that looked like it streamed but didn't. Manual testing only ever walks the path you already had in mind.

---

Built by [Wail Laksaci](https://github.com/waillaksaci) as a final-year Software Engineering project.
