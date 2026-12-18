# Task Assignment

Assigns tasks to employees and returns two solutions for the same dataset:

- **Minimum total cost**: the cheapest assignment.
- **Minimum makespan**: the assignment where the last employee finishes earliest.

The terms used here are defined in [GLOSSARY.md](GLOSSARY.md).

| Folder      | Content                                                                    |
|-------------|----------------------------------------------------------------------------|
| `backend/`  | Symfony 8.2 API (no database), served with `symfony server:start`          |
| `frontend/` | Nuxt 4 dashboard with TypeScript and Tailwind CSS                          |
| `data/`     | Sample dataset and the response fixtures generated from it, used by both   |
| `docker/`   | Dockerfiles for both services                                              |
| `docs/adr/` | Architecture decision records                                              |

## Quick start

Requirements: Docker with Docker Compose. Nothing else is needed on the host: PHP and Node
dependencies are installed inside the containers on startup.

```sh
git clone https://github.com/biancaserian8/task-assignment.git
cd task-assignment
docker compose up --build
```

The first start takes a few minutes (`composer install` and `npm install`). After a later
`git pull`, run `docker compose up --build` again to pick up dependency changes.

- Frontend: http://localhost:3000
- Backend: http://localhost:8000

The browser never calls the PHP backend directly. Every `/api/*` request goes to Nuxt, and the
server route `frontend/server/api/[...path].ts` forwards it to `NUXT_BACKEND_URL`
(`http://backend:8000` inside Docker). The backend URL is private runtime configuration and is
not sent to the browser.

## Assign tasks over HTTP

`POST /api/assign-tasks` returns both solutions. The endpoint stores nothing.

Use the sample dataset (`data/employees.json` and `data/tasks.json`) by sending an
empty body or `{}`:

```sh
curl -X POST http://localhost:3000/api/assign-tasks
```

Use your own dataset by sending both lists, in the same shape as the sample files:

```sh
curl -X POST http://localhost:3000/api/assign-tasks \
  -H 'Content-Type: application/json' \
  -d '{
        "employees": [{"employeeId": 1, "skillLevel": 2, "hourlyRate": 100}],
        "tasks":     [{"taskId": 1, "skillLevel": 1, "estimation": 1.5}]
      }'
```

The sample files never change. The examples use port 3000 (through Nuxt). Port 8000 answers the
same request directly.

### Input rules

- Send the body with the header `Content-Type: application/json`. An empty body needs no header.
- Send both `employees` and `tasks`, or neither. Only an empty body or `{}` selects the sample dataset.
- `{"employees": [], "tasks": []}` is a real dataset: no tasks gives cost 0 and makespan 0.
- `employeeId`, `taskId` and `skillLevel` are positive integers. IDs are unique within their list.
- `hourlyRate` (at most 1 000 000) and `estimation` in hours (at most 10 000) are positive numbers
  with at most 2 decimal places.
- At most 30 employees and 200 tasks.
- Unknown keys are rejected.

The rules are declared as validation attributes on the classes in `backend/src/Request/`.
A body that breaks a rule returns HTTP 400 with every problem found, as `path: message`:

```json
{
  "errors": [
    "employees[0].hourlyRate: This value should not be null.",
    "tasks[3].estimation: This value should be a multiple of 0.01."
  ]
}
```

A non-empty body sent without the JSON `Content-Type` header returns HTTP 415 in the same format.

### Response

HTTP 200 for every valid dataset, including infeasible ones:

```json
{
  "source": "sample",
  "status": "feasible",
  "unassignableTaskIds": [],
  "totalHours": 78,
  "minCost": {
    "assignments": [{ "taskId": 1, "employeeId": 8 }, "..."],
    "totalCost": 17460,
    "makespan": 51,
    "employees": [{ "employeeId": 1, "totalAssignedHours": 0, "cost": 0, "taskIds": [] }, "..."]
  },
  "minMakespan": {
    "assignments": ["..."],
    "totalCost": 24930,
    "makespan": 11,
    "employees": ["..."],
    "lowerBound": 11,
    "optimal": true
  }
}
```

- `source` is `sample` or `request`.
- `assignments` is sorted by `taskId`. `employees` lists every employee, sorted by `employeeId`,
  including employees with no tasks.
- Money is rounded to cents, half up.
- `status` is `feasible` or `infeasible`. Feasibility belongs to the dataset, so both variants
  share it. When a task has no eligible employee, `status` is `infeasible`, `unassignableTaskIds`
  lists every such task, and `minCost` and `minMakespan` are `null`.

## Assign tasks from the CLI

```sh
docker compose exec backend php bin/console app:assign-tasks
docker compose exec backend php bin/console app:assign-tasks --employees=../data/employees.json --tasks=../data/tasks.json
docker compose exec backend php bin/console app:assign-tasks --json
```

- Without `--employees` and `--tasks`, the command uses the sample dataset. Give both or neither.
- `--json` prints the same document as `POST /api/assign-tasks`.
- The files are validated with the same rules as the HTTP body.
- Exit codes: `0` feasible, `1` infeasible, `2` invalid input.

Paths are relative to `backend/`, the working directory inside the container.

## Backend structure

| Folder (`backend/src/`) | Content |
|---|---|
| `Controller/` | `AssignTasksController` (`POST /api/assign-tasks`), `HealthController` |
| `Command/` | `AssignTasksCommand` (`app:assign-tasks`), `ExportFixturesCommand` (`app:export-fixtures`) |
| `Request/` | The expected request body and its validation rules |
| `Resource/` | The response: `TaskAssignmentResource`, with one `VariantSolutionResource` per variant |
| `Service/` | `DatasetLoaderService` (request, files or sample to a dataset), `TaskAssignmentService` (computes both solutions), `MinCostService` (the cheapest assignment), `MinMakespanService` (the assignment that finishes earliest), `ResponseFixturesService` (the frontend's fixtures) |
| `Model/` | `Dataset`, `Employee`, `Task`, and the optimization's internal `OptimizationInput` and `OptimizationResult` |
| `Enum/` | `AssignmentStatus`, `DatasetSource`, `AssignTasksExitCode` |
| `Exception/` | `InvalidDatasetException` |
| `EventListener/` | Turns invalid requests into `{"errors": [...]}` responses |

## How the solutions are computed

**Minimum total cost.** Without capacity limits, the cheapest assignment gives each task to its
cheapest eligible employee. When several employees share the cheapest rate, the optimization picks the
split with the lowest makespan. The cost is always optimal.

**Minimum makespan.** This problem is NP-hard, so the optimization combines fast steps with a bounded
exact search (see [ADR 0001](docs/adr/0001-makespan-heuristic-with-bounded-branch-and-bound.md)):

1. First assignment: most constrained task first, longest first, to the least-loaded eligible employee.
2. Local search: move or swap tasks while that lowers the makespan, the number of employees at the
   makespan, or the cost.
3. Lower bound: the largest of the longest task, and, for every group of employees, the work that
   only that group can do divided by its size. On the sample dataset, 51 hours of skill-2 and
   skill-3 work over 5 eligible employees gives 10.2 hours, so a lower bound of 11 hours
   (every duration is a whole number of hours).
4. If the makespan is still above the lower bound: a depth-first branch-and-bound search, limited
   to 100 000 steps.

`optimal: true` means the makespan is proven minimal: it equals `lowerBound`, or the search
finished within its step limit. `optimal: false` means the makespan is the best found, and the true
minimum is between `lowerBound` and `makespan`. Among assignments with the same makespan, the
optimization then looks for the lowest cost, within a limit of 25 000 steps.

**Determinism.** The optimization uses no randomness and no time limit. Every tie is broken by a fixed
order (employee and task position, sorted by ID), so identical input gives identical output.

## Tests

```sh
docker compose exec backend php bin/phpunit
```

The suite covers:

- infeasible datasets (no eligible employee, no employees at all);
- widely varying hourly rates (0.01 to 1 000 000 per hour);
- highly skewed durations (one 100 h task with forty 0.25 h tasks);
- performance: 50 to 200 tasks and 5 to 30 employees, each dataset solved in under 1 second;
- determinism: identical input gives identical output;
- 300 small random datasets compared with an exhaustive search over every assignment;
- input validation, the sample fallback, the HTTP endpoint and the CLI.

## Shared data and fixtures

`data/` is shared by both services. Docker mounts it at `/data` (read-only for the frontend). The
backend reads it from `SAMPLE_DATA_DIR` (default `../data`), the frontend from
`NUXT_SAMPLE_DATA_DIR` (default `../data`).

| File | Content |
|---|---|
| `employees.json`, `tasks.json` | The sample dataset |
| `mock-results.json` | The backend's response for the sample dataset |
| `fixtures/infeasible.json` | A response for a dataset with a task nobody can do |
| `fixtures/validation-error.json` | A 400 response body |

The backend generates the last three files. Regenerate them after a change to the sample dataset, the
optimization or the response shape:

```sh
docker compose exec backend php bin/console app:export-fixtures
```

`ResponseFixturesTest` fails while a file differs from the live output. The frontend shows
`mock-results.json` as its first screen ([ADR 0002](docs/adr/0002-first-screen-shows-saved-results.md))
and type-checks all three files against its API types.

## Dashboard

http://localhost:3000 shows both solutions for a dataset:

- **Dataset**: the employees and tasks as JSON. Edit them or upload files, then press **Run** to
  send them to the backend. **Reset to sample** restores the sample dataset.
- **Variants compared**: total cost and makespan of both variants, and their difference.
- **Min Cost / Min Makespan** tabs. The selected tab is kept in the URL (`?variant=cost|makespan`).
- **Summary**: total cost, makespan, task count and the number of busy employees.
- **Assignments**: one row per task, with its task cost. The employee filter is kept in the URL
  (`?employee=3`).
- **Employee workload**: one bar per employee, relative to the makespan. Bottleneck employees are
  highlighted and idle employees are muted.
- **Timeline**: each employee's tasks back to back from 0 h, in task ID order.

When the dataset is infeasible, a message lists the unassignable tasks instead.

The page opens with the sample dataset and `mock-results.json`, without calling the backend. The
backend is called only by **Run**. Errors are shown in place: unreachable backend (with **Retry**),
invalid dataset (with the backend's messages), or any other error.

### Configuration

| Variable | Default | Effect |
|---|---|---|
| `NUXT_BACKEND_URL` | `http://localhost:8000` | Where the Nuxt server sends `/api/*` requests |
| `NUXT_USE_MOCK` | `false` | `true`: `POST /api/assign-tasks` returns `mock-results.json` without calling the backend; the dashboard disables editing and **Run** |
| `NUXT_SAMPLE_DATA_DIR` | `../data` | The shared `data/` folder |

```sh
NUXT_USE_MOCK=true docker compose up -d frontend
```

### Frontend structure

| Folder (`frontend/`) | Content |
|---|---|
| `server/api/` | `initial-state.get.ts` (sample dataset and saved results), `assign-tasks.post.ts` (mock mode or backend), `[...path].ts` (any other route to the backend). An unreachable backend gives 502 `{"errors": ["Backend unreachable"]}` |
| `shared/types/api.ts` | TypeScript types of the API contract |
| `shared/contract/fixtures.ts` | Type-checks the fixtures in `data/` against those types |
| `app/utils/` | Pure functions: the joins, exact money arithmetic, workload, timeline, comparison, URL parsing |
| `app/composables/` | `useTaskAssignment` (loading and runs), `useDashboardQuery` (URL state), `useSolutionView` (derived data as computed properties) |
| `app/components/` | `DatasetPanel`, `ComparisonPanel`, `VariantTabs`, `SummaryCards`, `AssignmentsTable`, `WorkloadChart`, `TimelineChart`, `InfeasibleNotice`, `RequestErrorNotice` |

Task costs are computed in integers (cents × centi-hours, as in the backend) and rounded half up to
cents only for display. The table's footer therefore equals the backend's `totalCost` when no filter
is set.

### Frontend checks

```sh
docker compose exec frontend npm test           # Vitest
docker compose exec frontend npm run typecheck  # vue-tsc, including the fixture check
```

How the API types stay in sync with the backend: a backend change makes `ResponseFixturesTest` fail
until the fixtures are regenerated, and `npm run typecheck` then fails for each field the types no
longer describe. A field the backend adds is not reported, because the dashboard ignores it.
