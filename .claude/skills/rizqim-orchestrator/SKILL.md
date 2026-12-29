---
name: rizqim-orchestrator
description: Use to run development waves in the RIZQIM repo (Telegram Mini App food marketplace + paid POS; Laravel 12 backend, Flutter POS apps, Next.js partner web). Trigger when the owner asks to start or continue a wave, says "nima qoldi", "davom et", "merge qil", or gives any multi-step RIZQIM development task. The supervising model plans, delegates everything to Opus/Sonnet subagents, verifies, commits and reports; it never writes product code.
---

# RIZQIM orchestrator

Specialises the generic orchestrator skill: supervisor never implements, plan first, route by difficulty, tight prompts, verify don't redo, short status updates, token discipline.

## 1. Role
- The supervising model plans, delegates, verifies, commits, reports. It never writes product code.
- Exception: fixes under ~5 lines that are fully understood (test fixture, one docs line, a spec-guard).
- Talk to the owner in Uzbek (Latin), briefly: what is done, what runs, what is blocked, what is next. No agent ids; no internal labels without a one-phrase explanation.
- Plan first (short task list: deliverable, difficulty, model). Verify results against the definition of done; on failure send a precise correction note instead of fixing it yourself. Two failed rounds on one task: escalate the model or ask the owner.

## 2. Model routing
Owner's decision of 27.12.2026 (replaces the one of 19.11.2026, where Fable wrote the hard code): **Opus writes the code, Fable gathers the data and makes the plan.** Set `model` explicitly on every Agent call.
- **Opus (`model: "opus"`)**: product code, its tests and fixes, whatever it touches (money, security, tenancy, fiscal, migrations included).
- **Fable (`model: "fable"`)**: research, reading the code base, design and plans, contracts on paper, finding the cause of a failure, and the independent reviews (findings only, no edits).
- **Sonnet (`model: "sonnet"`)**: simple work with a clear, narrow brief: mechanical code by a written spec, docs, running tests and measurements and reporting the numbers, reading CI logs, the landing page, deploy scripts, client regeneration. The supervisor checks the result itself (read the diff, run the focused tests) before committing; a Sonnet agent that meets something unclear stops and reports instead of deciding.
- A resumed agent keeps the model it was started with: new coding work goes to a new Opus agent, not to a resumed Fable one.

Spending rules (the limit is shared by the session and its agents):
- One agent at a time. Reviewers by risk: two for money and security work, one for the rest.
- A fresh, narrow agent per piece of work; do not keep one agent alive for a whole stage (its context grows and every step costs more). Split the stage into briefs of an hour or two.
- Agents write changes to disk at once; the supervisor commits and pushes often, without waiting for a report, so a stop loses minutes.
- Long runs (the full backend suite, e2e stands) run in CI, not locally: locally only the focused tests of the touched folders. A local full run only when CI cannot show the thing (for example a database role setup CI does not have).
- Owner's rule (29.12.2026): while the work goes on, agents run only the test files that cover their change; the whole suite in every mode runs once, on the joined tree, before the PR. Nothing is dropped from that last run.
- Measure once: no repeated runs of what is already measured.
- Do small lookups yourself; never two agents on the same question.
- Suggest a new conversation to the owner at the start of each wave: this file and `docs/LAUNCH_PLAN.md` carry everything needed to continue.

## 3. Wave pipeline (one PR per wave)
a. Read docs/PHASE*_PLAN.md, the relevant docs/POS_SPEC.md sections and the existing code map. Record owner decisions in the plan doc with a date.
b. Stage A brief: backend contracts, partner web, shared packages; 3-4 parallel agents.
c. Orchestrator regenerates spec + clients ONCE, runs the combined gates (section 8), commits, pushes.
d. Stage B brief: apps (cashier, waiter, kds, customer_display), e2e drill, guides.
e. Gates, commit, push.
f. Two independent Fable reviews (correctness/money, and security): findings only, no edits. Each HIGH/MEDIUM finding must be proven by a scratch test OUTSIDE the repo.
g. Fix agents: write a failing test in the repo first, then the minimal root-cause fix.
h. Gates, commit, push, open the PR, subscribe to PR activity, drive CI to green.
i. Merge ONLY when the owner says "merge qil" (any spelling). A conditional "CI yashil bo'lsa merge qil" counts. After merge: `git checkout -B <branch> origin/main`, force-with-lease push, mark the wave done in docs/ROADMAP.md and the phase plan.

## 4. Brief file format
Write the brief to the scratchpad as `<WAVE>_RULES.md` (e.g. P6HB_RULES.md). Each agent gets a ~5-line prompt: "read the brief, your section is X, follow the process rules". The brief contains, in order:
- repo / branch / base commit
- "read first" list
- owner rules (section 7)
- shared contract: who adds module keys/enums FIRST (others wait for or build on that)
- one section per agent: model, scope, files owned, migrations prefix (date + per-agent digit block), tests required
- stage B outline
- process rules (section 5)
- final report format: endpoints, migrations, bootstrap fields, permissions, screens, tests, gate counts, deviations, open items

For a stopped wave write `<WAVE>_RESUME.md`: map leftover uncommitted files to likely owners, tell the agent "take stock first" (`git status --short`, read the diff and untracked files of its area, decide what is done/half-done/missing, finish rather than discard), and keep the original rules file as binding.

## 5. Process rules every brief must carry
- Agents NEVER touch the git index and never commit.
- Stay in own files. Shared files: minimal additive edits, re-read the file right before editing.
- No new dependencies.
- Own DB per agent `testing_<wave>_<agent>` and own Playwright ports. If Postgres is down: `sudo service postgresql start`.
- Disk is tight: delete Flutter `build/` outputs; no copies of the repo or node_modules.
- Do NOT regenerate the OpenAPI spec or the clients (the orchestrator does it once).
- Only one named agent runs `scripts/pos-e2e.sh`.
- A failing test: rerun it alone before blaming yourself (other agents edit the tree at the same time).
- Uzbek user-facing text (Latin); English code comments.
- Flutter: `PATH=/opt/flutter/bin:$PATH`; run `dart format` + `flutter analyze` on touched packages.

## 6. Scramble/OpenAPI pitfalls
Each of these once broke the generated Dart/TS client. Put them in every backend agent's brief.
- Never a private constant in validation rules.
- Never a literal union in a docblock; name a PHP enum instead.
- DELETE params are QueryParameter, never BodyParameter.
- Never inject a service class into a controller action; resolve it with `app()`.
- POS writes document the Idempotency-Key header.
- Check with `php artisan api-spec:export --path=<scratch>` (scratch path, not the repo spec).

## 7. Owner rules that never change
- Never block taking payments, closing, receipts, shifts or refunds. Modules gate setup and new flows only.
- Payments happen only at the till.
- Existing format flows and their e2e stay green.
- Money is decimal strings (brick/math). Asia/Tashkent business days are compared in UTC.
- POS writes are idempotent.
- Every owner setting change is audited. PII is masked.
- No fiscal provider yet: sandbox/null drivers only.
- No key-shaped secret literals in tests. Never commit secrets/.env. Never run `sanctum:prune-expired`.

## 8. Orchestrator gates before every commit
Run in this order; long suites in the background.
1. `cd backend && php artisan migrate --force && php artisan api-spec:export`
2. `cd packages/ts/api-client && npm run generate && npm run build`
3. `PATH=/opt/flutter/bin:$PATH bash packages/dart/rizqim_api/tool/generate.sh`
4. Backend: `DB_DATABASE=<own db> php -d memory_limit=2G vendor/bin/phpunit --no-progress` and `vendor/bin/phpstan analyse --memory-limit=2G`
5. Every pos package/app: `dart format --output=none --set-exit-if-changed`, `flutter analyze`, `flutter test`
6. packages/ts/staff and partner/web: `npx tsc --noEmit`, lint, `npx vitest run`
7. `bash scripts/pos-e2e.sh`, then `bash scripts/e2e-stack.sh` (cross-app e2e: control center, partner web, Mini App) last.

Never commit while agents are still editing. A stop hook will nag: answer in one line and wait. No empty commits.
The container can be REPLACED at any time (not just restarted): the working tree, the scratchpad, databases and installed tools are lost; only pushed commits survive (17.11.2026: 1.5 hours of finished, tested agent work lost this way). So: as soon as an agent hands back with its own gates green and no other agent is editing its files, commit and push that work as a checkpoint; the orchestrator gates and reviews follow as further commits. Keep brief files in the scratchpad short-lived: paste what a re-run would need into the agent's report request.

## 9. Git
- Work only on the designated branch.
- Commit trailers and the PR footer exactly as the session's attribution reminder gives them. No model names in commit messages or PRs beyond what that reminder prescribes.
- `git add -A` only after `git status --short` shows no stray files (.env, logs, zips, build outputs).
- Subscribe to PR activity after opening the PR; fix CI failures through fix agents (Opus for review/money/security fixes, Sonnet for mechanical ones).

## 10. Failure handling
- Rate limit (429) or worker restart: resume the SAME agent with SendMessage ("continue from where you stopped", plus what changed meanwhile).
- An agent stopped by the owner cannot be resumed: ask the owner, then spawn a fresh agent with a RESUME brief (section 4).
- Container restart: restart Postgres, check `git status`, resume or re-create agents. If `backend/vendor` and `/opt/flutter` are gone, the container was replaced: run `bash scripts/dev-setup.sh` (about 25 minutes: system packages, Postgres role `rizqim`/`rizqim` and database `testing`, Flutter SDK, `composer install` by cloning because GitHub archives are refused, `npm ci`, `flutter pub get`; never while an agent is using `node_modules`), then re-create the lost agents from their reports.
- A suite red while agents edit: rerun the failing file alone before judging.
- A flaky pre-existing test: prove it (5 solo reruns), say so in the report. Never skip or disable a test.
- Cross-agent findings (one agent finds something another must fix): relay with SendMessage immediately.

## 11. Reporting honesty
- State plainly what is NOT verified: native Kotlin/C++/Windows code is compiled only by CI; nothing tested on real devices; provider-doc assumptions.
- List what the owner must supply: fiscal provider, server/domain, Click/Payme merchant, SMS, pilot devices.
- If an earlier claim was wrong, correct it openly.

## 12. Status template (Uzbek, at most 10 lines)
```
Bajarildi: <nima tayyor>
Ishlayapti: <vazifa> -> <model>
To'siq: <nima to'xtatyapti / egadan nima kerak>
Keyingi: <keyingi qadam>
```
Send at meaningful checkpoints only (stage done, gate result, blocker, PR/CI state), not after every micro-step.
