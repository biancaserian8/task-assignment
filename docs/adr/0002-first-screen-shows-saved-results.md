# The dashboard's first screen shows saved results, not a live backend call

On page load the dashboard reads the sample dataset and `mock-results.json`, the backend's saved response for that dataset, through one Nuxt server route. It does not call the backend. The first view is instant and works while the backend is still starting; **Run** sends the edited dataset to the real backend. `NUXT_USE_MOCK=true` (default `false`) is a separate switch that turns the backend off entirely: then Run is disabled and the editors are read-only, because the mock ignores the dataset sent.

## Considered Options

- **Call the backend on page load with the sample dataset.** Always live, but the first screen depends on the backend being up and the dashboard has two ways of getting its first results.

## Consequences

The first screen is correct only while `mock-results.json` equals what the backend returns for the sample dataset. A backend PHPUnit test enforces this, and the same file is type-checked against the frontend's API types. Do not delete that test: without it the first screen can go stale silently. Regenerate it with `php bin/console app:export-fixtures` whenever the sample dataset, the algorithm or the response shape changes.
