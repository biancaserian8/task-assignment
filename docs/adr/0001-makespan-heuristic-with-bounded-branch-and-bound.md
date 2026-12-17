# Makespan variant: heuristic and bounded branch-and-bound, not an external solver

Minimising makespan under skill-level eligibility is NP-hard. No method is both guaranteed optimal and guaranteed fast for every dataset up to 200 tasks and 30 employees. We solve it in pure PHP, in four steps:

1. A greedy assignment: most constrained task first, longest task first, to the least-loaded eligible employee.
2. Local search with moves and swaps.
3. A comparison with a lower bound computed per group of employees.
4. Only if a gap remains: a depth-first branch-and-bound with symmetry pruning and a fixed limit on the number of search steps.

The solution reports `lowerBound` and `optimal`, so a result that is not proven optimal is visible.

## Considered Options

- **Exact search with a time limit.** Rejected. A wall-clock limit makes the output depend on machine speed, and the output must be identical for identical inputs. The search counts its steps instead.
- **Google OR-Tools CP-SAT.** Rejected. It gives the strongest proofs of optimality, but it has no PHP binding, so it needs a separate Python service in the compose stack. It is also deterministic only when it runs single-threaded without a time limit, which removes the guarantee on running time.
- **Min-cost flow or max-flow (successive shortest paths).** Not used as the method. It is exact only when tasks can be split between employees, and tasks here cannot be split. It remains an option for a stronger lower bound.

## Consequences

On some datasets, mostly datasets with widely spread durations, the makespan solution is near-optimal and flagged `optimal: false`. The cost tie-break inside the makespan variant is also best effort, within its own step limit. Switching to an external solver later means adding a service, not only replacing a class.
