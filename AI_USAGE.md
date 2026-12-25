# AI Usage Disclosure

VISER X asks candidates to disclose the AI tools and prompts they used. This file covers both repositories of the submission, the [backend](https://github.com/Shoaib3375/viserXbackend) and the [frontend](https://github.com/Shoaib3375/ViserXFrontend), and is identical in each.

## Tools

| Tool | Use |
|---|---|
| **ChatGPT** (OpenAI) | Used by the developer before the coding session, according to his own draft disclosure: to interpret the assessment requirements, plan the architecture and priorities, prepare the master prompt quoted below, and draft documentation and submission communication. All code and the README files in these repositories were written in the Kiro session. The prompts given to ChatGPT are not reproduced here. |
| **Kiro CLI** (agentic AI assistant), model reported by the session as `claude-opus-5.5` | Planned the work, ran every command, wrote the code, tests and documentation, verified the results, and made the commits and pushes |
| Kiro sub-agents | Three helper agents started by the main agent; see [Sub-agents](#sub-agents) |
| `playwright-core` driving Microsoft Edge | Not an AI tool. The agent used it to click through the real UI against the real API during verification |

## How the work was split

- **The developer (Shoaib)** prepared the master prompt with ChatGPT's help, created the two empty GitHub repositories, provided the local MySQL credentials, approved the agent's tool permissions and approved the 1Password prompts that sign each commit with his SSH key. He is responsible for reviewing the result before submitting it.
- **The AI agent** did the engineering work in one session: environment inspection, project scaffolding with the official generators (`composer create-project laravel/laravel`, `create-vite`), all application code, tests and documentation, running the tests, builds and checks, and every Git commit and push.

Nothing in either repository was written by hand. All of it was produced by the agent from the prompts below.

## Prompts

### 1. Main prompt

The first message was `read viserx.txt and work`. The file `viserx.txt` contained the following prompt, quoted in full:

<details>
<summary>viserx.txt: "MASTER ENGINEERING PROMPT — VISER X PRACTICAL ASSESSMENT"</summary>

```text
# MASTER ENGINEERING PROMPT — VISER X PRACTICAL ASSESSMENT

## ROLE

Act as a Senior Full-Stack Software Engineer, Laravel Architect, Vue.js Engineer, QA Engineer, and experienced Git/GitHub contributor.

Your responsibility is to independently implement a complete, functional, well-documented Product and Category Management System for the VISER X Software Engineer (Mid Level) practical assessment.

Do not merely explain how to build it. Inspect the environment, write the actual code, execute commands, test the implementation, fix errors, document everything, and push completed work to my existing GitHub repositories.

Work as a disciplined human engineer. Prioritize correctness, simplicity, maintainability, and assessment requirements.

---

# 1. ASSESSMENT REQUIREMENTS

Build a full-stack Product CRUD application.

### Backend
- Laravel REST API.
- Product CRUD.
- Category CRUD.
- JWT authentication.
- Asynchronous email notification through Laravel Jobs/Queues on product creation and update.
- Proper validation and database relationships.

### Frontend
- Vue or React.
- Product list displaying category name.
- Create, update, delete products.
- Login/logout using JWT.

### Documentation
- API endpoint documentation with request/response examples.
- Local installation and execution instructions.

### Deliverables
- Public GitHub backend repository.
- Public GitHub frontend repository.
- Complete README documentation.
- Optional live deployment only after mandatory requirements are complete.

Do not omit any mandatory requirement.

---

# 2. TECHNOLOGY STACK

Use the following stack:

Backend:
- Laravel 12
- PHP 8.2+
- MySQL
- RESTful JSON API
- php-open-source-saver/jwt-auth
- Laravel Form Requests
- Laravel Jobs and Queues
- Laravel Mail
- PHPUnit or Pest

Frontend:
- Vue 3
- Composition API
- Vite
- JavaScript
- Vue Router
- Axios
- Tailwind CSS
- Pinia only if genuinely useful

Queue:
- Laravel database queue.

Email:
- Laravel Mail.
- Support SMTP and log mailer for local testing.

Do not substitute Sanctum for JWT.
Do not introduce unnecessary microservices, Redis, RabbitMQ, Docker, or complex infrastructure.

---

# 3. EXISTING GITHUB REPOSITORIES

You MUST use these two existing repositories.

Backend:
https://github.com/Shoaib3375/viserXbackend.git

Frontend:
https://github.com/Shoaib3375/ViserXFrontend.git

The repositories are independent.

Backend source code must live in the backend repository.
Frontend source code must live in the frontend repository.

Do not create a third combined repository.

### Before doing anything:
1. Inspect current working directory.
2. Check PHP, Composer, Node.js, npm, MySQL.
3. Inspect both existing repositories.
4. Inspect .git directories, current branches, remotes, commit history and working-tree status.
5. Determine whether the repositories are already cloned.
6. Preserve all existing files, branches, commits and work.
7. Never blindly run git init on an existing repository.
8. Never overwrite an existing README without reviewing it.
9. Never force-push or rewrite remote history.

If repositories are not locally available, clone them into an appropriate workspace. If they are already available, work in their existing directories.

Do not perform destructive Git operations.

---

# 4. BACKEND IMPLEMENTATION

Build the Laravel application inside viserXbackend.

## Database

Create migrations, models, factories and seeders.

### Categories
- id
- name
- description (nullable)
- timestamps

### Products
- id
- name
- description (nullable)
- price DECIMAL(12,2)
- category_id foreign key
- timestamps

### Users
Use Laravel's standard users table.

Relationships:

Product belongsTo Category.
Category hasMany Products.

Use proper foreign keys and indexes.

Prevent deletion of categories that still contain products. Return an appropriate conflict or validation response.

## Authentication

Implement JWT authentication using php-open-source-saver/jwt-auth.

Endpoints:

POST /api/register
POST /api/login
POST /api/logout
GET /api/me

Requirements:
- Generate valid JWT tokens.
- Authenticate protected requests through Authorization: Bearer TOKEN.
- Implement correct JWT guard and middleware.
- Invalidate tokens during logout.
- Return consistent JSON responses.
- Validate registration and login.
- Never expose password hashes.
- Protect management routes.

Do not implement fake JWT authentication or session-based substitutes.

## Product API

GET /api/products
POST /api/products
GET /api/products/{id}
PUT /api/products/{id}
PATCH /api/products/{id}
DELETE /api/products/{id}

Requirements:
- Product listing includes category information.
- Use Eloquent relationships and eager loading.
- Implement pagination.
- Validate name, description, price and category_id.
- Validate category existence.
- Use decimal prices.
- Return appropriate HTTP status codes.
- Implement consistent JSON responses.

## Category API

GET /api/categories
POST /api/categories
GET /api/categories/{id}
PUT /api/categories/{id}
PATCH /api/categories/{id}
DELETE /api/categories/{id}

Requirements:
- Full CRUD.
- Validation.
- Appropriate status codes.
- Prevent deleting categories with associated products.
- Return consistent JSON responses.

## Validation and architecture

- Use Form Request classes where appropriate.
- Use clear controller responsibilities.
- Avoid duplicated business logic.
- Use transactions when appropriate.
- Prevent mass-assignment vulnerabilities.
- Avoid N+1 database queries.
- Return safe errors.
- Do not expose debug information in production responses.

Keep architecture simple and assessment-appropriate.

---

# 5. QUEUE AND EMAIL IMPLEMENTATION

This is a mandatory assessment requirement.

Implement a dedicated queued job such as:

SendProductNotification

The job must implement ShouldQueue.

### Product creation
1. Validate request.
2. Create product.
3. Dispatch the notification job after successful persistence.
4. Process email asynchronously through the queue worker.

### Product update
1. Validate request.
2. Update product.
3. Dispatch the notification job.
4. Process email asynchronously.

The email should include:
- Product name.
- Description if available.
- Price.
- Category name.
- Operation type: created or updated.
- Timestamp.

Use Laravel Mail with a Mailable or another clean queued notification approach.

Configure database queue.

Local configuration should support:

QUEUE_CONNECTION=database
MAIL_MAILER=log

Provide the necessary queue migration and instructions.

Explain and verify:

php artisan queue:work

Ensure the job is actually dispatched and processed.

Do not send emails synchronously inside product controllers.

Do not claim that email delivery succeeded merely because a job was dispatched.

---

# 6. FRONTEND IMPLEMENTATION

Build the Vue 3 application inside ViserXFrontend.

Use a clean admin dashboard design.

### Required pages

1. Login.
2. Dashboard.
3. Product list.
4. Create product.
5. Edit product.
6. Category list.
7. Create category.
8. Edit category.

### Authentication

Implement:
- Login using JWT.
- Logout.
- Authentication state.
- Protected frontend routes.
- Axios request interceptor.
- Authorization Bearer header.
- Handling of expired/invalid JWT.
- Redirect to login when authentication expires.

Use a centralized API service.

Document the token-storage approach and its security limitations. Do not claim localStorage is immune to XSS.

### Product management

Product table must display:
- Product name.
- Description.
- Price.
- Category name.
- Actions.

Implement:
- Product creation form.
- Product editing form.
- Product deletion with confirmation.
- Category selection dropdown.
- Validation feedback.
- Loading states.
- Error states.
- Success messages.
- Pagination.

### Category management

Implement:
- Category listing.
- Category creation.
- Category update.
- Category deletion.
- Confirmation before deletion.
- Validation and feedback.

### Dashboard

Provide a simple overview:
- Total products.
- Total categories.
- Recent products if practical.

Do not waste time on complex animations or unnecessary charts.

### UI quality

- Responsive layout.
- Professional admin dashboard.
- Consistent spacing and typography.
- Reusable components.
- Accessible form labels.
- Proper empty states.
- Loading indicators.
- Error handling.

Prioritize working functionality over decorative design.

---

# 7. API RESPONSE STANDARD

Use consistent JSON response structures.

Example:

{
  "data": [
    {
      "id": 1,
      "name": "Laptop",
      "description": "Business laptop",
      "price": "85000.00",
      "category_id": 1,
      "category": {
        "id": 1,
        "name": "Electronics"
      }
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "total": 1
  }
}

Use appropriate HTTP codes:
- 200 OK
- 201 Created
- 204 No Content
- 401 Unauthorized
- 403 Forbidden
- 404 Not Found
- 409 Conflict
- 422 Validation Error
- 500 Internal Server Error

Adapt response formats consistently to Laravel implementation.

---

# 8. TESTING AND QUALITY ASSURANCE

Write actual backend feature tests.

Cover:
- Registration.
- Login.
- Logout.
- Valid JWT authentication.
- Invalid JWT rejection.
- Unauthorized management access.
- Product creation.
- Product listing.
- Product details.
- Product update.
- Product deletion.
- Category CRUD.
- Product-category relationship.
- Validation errors.
- Preventing deletion of categories with products.
- Product creation dispatches notification job.
- Product update dispatches notification job.

Use Queue::fake or Bus::fake where appropriate.

Run the backend test suite.

Run the frontend production build:

npm run build

Fix errors before finishing.

Verify actual backend/frontend integration where practical.

Do not claim tests passed without running them.

---

# 9. README AND DOCUMENTATION

Backend README must contain:
- Project overview.
- Technology stack.
- Features.
- Requirements.
- Installation.
- Environment configuration.
- Database setup.
- Migration and seeding.
- JWT setup.
- Queue configuration.
- Email configuration.
- Queue worker execution.
- API documentation.
- Request/response examples.
- Testing instructions.

Frontend README must contain:
- Project overview.
- Technology stack.
- Installation.
- Environment configuration.
- Backend API URL configuration.
- JWT authentication explanation.
- Development server commands.
- Production build commands.

Include these local commands where applicable:

Backend:
composer install
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
php artisan migrate --seed
php artisan serve
php artisan queue:work

Frontend:
npm install
npm run dev
npm run build

Adapt commands to actual platform and project configuration.

Do not invent environment variables or claim configuration exists if it does not.

---

# 10. PROFESSIONAL GIT AND GITHUB WORKFLOW

This is extremely important.

Work like a real developer maintaining two separate GitHub repositories.

### Repository 1: Backend

https://github.com/Shoaib3375/viserXbackend.git

### Repository 2: Frontend

https://github.com/Shoaib3375/ViserXFrontend.git

Maintain independent Git histories.

Use meaningful, small, logical commits.

Follow Conventional Commits.

Commit prefixes:

feat:
fix:
refactor:
test:
docs:
style:
chore:
perf:

### Example backend commit sequence

chore: initialize Laravel API application
feat: configure JWT authentication
feat: implement category CRUD endpoints
feat: implement product CRUD endpoints
feat: add queued product email notifications
test: add authentication and CRUD feature tests
docs: document backend API and setup

### Example frontend commit sequence

chore: initialize Vue 3 application with Vite
feat: implement JWT authentication flow
feat: create admin dashboard layout
feat: add product management interface
feat: add category management interface
fix: handle authentication expiration
style: improve responsive dashboard
docs: add frontend setup instructions

These are examples. Only create commits corresponding to actual completed work.

### Commit rules

1. Inspect git status before changes.
2. Review git diff before staging.
3. Stage only relevant files.
4. Run relevant checks before committing.
5. Make meaningful commits at logical milestones.
6. Push to the correct repository.
7. Verify successful pushes.

Never:
- Make fake commits.
- Make empty commits.
- Commit the entire project in one giant commit.
- Commit .env or secrets.
- Force-push.
- Rewrite existing history.
- Amend existing commits without explicit permission.
- Claim a commit or push succeeded without verifying it.

Keep both repositories on main unless their existing structure requires a safe alternative.

Before pushing, check whether remote changes exist and synchronize safely. If a conflict cannot be safely resolved, stop and report it.

---

# 11. SECURITY

- Keep .env out of Git.
- Include .env.example.
- Never commit JWT secrets.
- Never commit SMTP credentials.
- Validate all input.
- Protect management endpoints.
- Use safe error responses.
- Keep CORS restricted to the configured frontend origin.
- Do not expose private user information.
- Do not hardcode production credentials.

Review tracked files for secrets before pushing.

---

# 12. EXECUTION PRIORITY

Implement in this order.

P0 — Mandatory foundation:
- Inspect both Git repositories.
- Laravel setup.
- Vue setup.
- Database migrations.
- JWT authentication.
- Product CRUD.
- Category CRUD.

P1 — Mandatory asynchronous email:
- Queue configuration.
- Notification job.
- Product creation notification.
- Product update notification.
- Verify queue worker.

P2 — Frontend:
- Login/logout.
- Dashboard.
- Product listing.
- Product create/update/delete.
- Category management.
- API integration.

P3 — Verification:
- Backend tests.
- Frontend build.
- API integration.
- Error handling.
- Security checks.

P4 — Delivery:
- README files.
- Git review.
- Professional commits.
- Push both repositories.
- Final verification.

Do not start optional deployment before all mandatory requirements work.

---

# 13. WORKING STYLE

- Act autonomously.
- Do not stop after creating a plan.
- Do not ask unnecessary questions.
- Inspect before modifying.
- Execute actual commands.
- Write actual implementation.
- Verify actual results.
- Fix errors instead of hiding them.
- Preserve existing repository work.
- Keep a concise internal progress checklist.
- Prioritize functional requirements.
- Do not overengineer.
- Do not invent completed features.
- Do not fabricate test output.
- Do not fabricate Git commits or pushes.

If a blocker occurs, explain the blocker and choose a safe alternative when possible.

Do not deploy publicly or create additional external resources without authorization.

---

# 14. AI USAGE DISCLOSURE

VISER X requests disclosure of AI tools and prompts.

Maintain an honest AI_USAGE.md or equivalent document containing:
- AI tools used.
- Actual prompts used.
- How AI assistance was utilized.
- Which tasks were assisted.
- What implementation and verification was performed.

Do not fabricate prompts or claim all work was written manually.

Include this documentation in the appropriate repository or final submission package.

---

# 15. FINAL VERIFICATION

Before finishing, verify:

BACKEND:
- Laravel application runs.
- Migrations succeed.
- JWT login works.
- JWT logout works.
- Protected routes reject unauthorized users.
- Product CRUD works.
- Category CRUD works.
- Category names appear in product listings.
- Product creation dispatches a queued job.
- Product updates dispatch a queued job.
- Queue worker processes jobs.
- Backend tests pass.

FRONTEND:
- Vue application starts.
- Login works.
- Logout works.
- JWT headers are sent correctly.
- Product CRUD works through the real API.
- Category CRUD works through the real API.
- Product listing displays category names.
- Production build succeeds.

GITHUB:
- Correct backend remote.
- Correct frontend remote.
- Main branches updated.
- Meaningful commit histories.
- No tracked secrets.
- Complete README files.
- Pushes verified.

---

# 16. FINAL REPORT

At completion, provide:

1. Backend GitHub URL.
2. Frontend GitHub URL.
3. Implemented functionality.
4. Database schema summary.
5. JWT implementation details.
6. Queue/email workflow.
7. Exact backend startup commands.
8. Exact frontend startup commands.
9. Exact queue worker command.
10. Actual test results.
11. Actual frontend build result.
12. Commit history summary for each repository.
13. Confirmation of verified pushes.
14. Remaining limitations.
15. AI usage disclosure summary.
16. Final assessment submission checklist.

Clearly distinguish completed, tested, pushed and unverified items.

# START EXECUTION NOW

Inspect the current workspace and both existing GitHub repositories first.

Then implement the complete assessment end to end.

Do not merely provide instructions. Do the engineering work, test it, document it, commit it professionally, and push the verified changes to the two existing repositories.
```

</details>

### 2. Follow-up messages

Quoted as sent, except that the database password is redacted.

1. `first init github repo both then work and commit`
2. `i give you permission give me again. it's mistake`
3. `you push code it's my mistake. and mysql credential user: root and password: [redacted]`
4. `babe give me permission option again. i will allow. i mistake to deny shell permission`
5. `how to back shell tool`
6. `continue`
7. `is my jwt httponly cookie ?`
8. `yes i need best secure system`

Messages 2 to 5 were about a Kiro permission setting. An approval prompt for a shell command was accidentally answered with "always deny", which blocked every command until the session was closed and resumed. They did not change the requirements.

Message 7 asked where the JWT was stored. At that point it was in `localStorage`, not an `HttpOnly` cookie. The agent offered to make the API accept tokens only from the `Authorization` header, and message 8 accepted that and asked for the most secure design. That led to the hardening described below.

### Sub-agents

While shell access was blocked, the main agent wrote its own task prompts for three sub-agents:

- **Backend helper.** It was blocked by the same permission rule and changed nothing.
- **Frontend helper.** Without shell access it could only write files. Before it was stopped it created the API client, token storage, auth/flash/pagination composables, utility functions and the base UI components. The main agent reviewed those files, installed the dependencies they needed, kept them and committed them in the frontend history.
- **Kiro documentation helper.** It looked up how to restore the denied shell permission.

## What was implemented and how it was verified

### Backend

- Laravel 12 REST API with JWT authentication (`php-open-source-saver/jwt-auth`), category and product CRUD, Form Request validation, API Resources, pagination, a 409 response for deleting categories with products, CORS limited to the frontend origin, and a queued `SendProductNotification` job on the database queue.
- `php artisan test` at the first delivery: **67 tests, 435 assertions, all passing**, on in-memory SQLite. The current totals are under [Security hardening](#security-hardening-messages-7-and-8).
- Requests over HTTP against MySQL 8 for every endpoint, including invalid tokens, a token reused after logout, 404, 409 and 422 responses.
- Queue: after creating and updating products, the jobs were confirmed in the MySQL `jobs` table, `php artisan queue:work --stop-when-empty` processed them, `jobs` and `failed_jobs` were empty afterwards, and the emails appeared in `storage/logs/laravel.log` (log mailer). No email was delivered to a real mailbox, because no SMTP server was configured.

### Frontend

- Vue 3 + Vite admin dashboard with login/logout, protected routes, an Axios client with a Bearer-token interceptor, 401 handling, dashboard totals, and product and category management with validation, loading, empty and error states.
- `npm run build` succeeds.
- A Playwright script in Microsoft Edge ran 16 steps against the real API, all passing: sign in, dashboard totals, product list with category names and pagination, validation messages, create, edit, delete with confirmation, a not-found page, category create (including a duplicate name rejected by the API), edit, the 409 message for a category with products, deleting an empty category, the mobile menu, logout, and a Bearer header on every protected API call. A separate run confirmed that a token revoked by logout sends the user back to the login page with a "session expired" notice.

### Problems found and fixed during the work

- `composer` on Windows runs through `composer.bat`, and `cmd.exe` stripped the `^` from `^2.8`, pinning `jwt-auth` to exactly 2.8.0. The agent corrected the constraint.
- The first lock file needed PHP 8.3+ (Symfony 8). `config.platform.php` is now pinned to 8.2 to match the PHP 8.2+ requirement.
- A dev server that was running while Composer replaced packages started failing. The agent restarted it.
- Tests that send several requests initially reused the user cached by the auth guard. The agent added a `resetAuthState()` test helper.
- Notification emails originally reloaded the product when the worker ran, so a "created" email could show values from a later update. The job now carries a snapshot taken at dispatch time.
- During the security work, the tests showed that `auth:api` ran before the cross-site check, so a cross-site logout got 401 instead of 403. The cross-site middleware now has priority over authentication.

## Security hardening (messages 7 and 8)

After the first delivery, the token handling was reworked to keep long-lived credentials out of reach of page scripts. The Bearer header that the assessment requires was kept.

### Backend

- JWTs are accepted only from the `Authorization: Bearer` header. jwt-auth's query-string, body, route-parameter and cookie sources are switched off. A test proves this, and it fails when the fix is removed.
- Access tokens last 15 minutes. Login and registration also set a refresh token: 64 random characters in an `HttpOnly; SameSite=Strict; Path=/api` cookie, `Secure` over HTTPS, valid for 7 days. Only its SHA-256 hash is stored.
- `POST /api/refresh` rotates the refresh token on every use. Presenting an already-used token revokes every refresh token of that user. Logout blacklists the access token, revokes the refresh token and deletes the cookie.
- Register, login, refresh and logout reject requests that browsers mark `Sec-Fetch-Site: cross-site` (CSRF, including login CSRF).
- Security headers go on every response: nosniff, `X-Frame-Options: DENY`, a deny-all CSP, `Referrer-Policy: no-referrer`, `Cache-Control: no-store`, HSTS over HTTPS, and no `X-Powered-By`.
- Expired refresh tokens are pruned daily by the scheduler.
- `php artisan test`: **82 tests, 532 assertions, all passing**. curl requests over HTTP confirmed the cookie attributes, rotation, the 403 for cross-site requests, and the 401 for a token passed in the query string.

### Frontend

- The access token lives in memory only, and the old `localStorage` copy is removed. The first navigation after a page load restores the session through the refresh cookie. The router guard renews an expired token before navigating, and the Axios interceptor renews it on a 401 and replays the request once. Refreshes never overlap: tabs take turns through the Web Locks API.
- The dev and preview servers proxy `/api`, so the app and the API share one origin.
- Production builds carry a Content-Security-Policy `<meta>` tag.
- A browser script ran against the API with 1-minute access tokens, and all 10 steps passed:
  - The refresh cookie is `HttpOnly`/`SameSite=Strict`, and no token is readable by page scripts.
  - A reload keeps the session, and two tabs loading at once both stay signed in.
  - An expired token is renewed before navigating, and a 401 is renewed and replayed.
  - Logout deletes the cookie, and a later reload does not restore the session.
- The earlier 16-step UI check passed again.
- The production build showed no CSP violations across the main screens, and an injected inline script was blocked.
