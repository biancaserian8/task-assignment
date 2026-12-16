# Task Assignment

Assigning every task to an eligible employee so that a chosen objective (cost or completion time) is as low as possible.

## Language

### Inputs

**Employee**:
A person who can execute tasks one after another, identified by `employeeId`, with a skill level and an hourly rate.
_Avoid_: Worker, resource

**Task**:
A unit of work identified by `taskId`, with a required skill level and a duration.
_Avoid_: Job, ticket

**Skill Level**:
A positive whole number; for an employee it is what they can do, for a task it is the minimum it requires.

**Duration**:
The estimated number of hours a task takes (the `estimation` field in input data).
_Avoid_: Estimation, effort

**Hourly Rate**:
What an employee costs per hour of work.

**Dataset**:
The employees and tasks a solution is computed for.
_Avoid_: Instance, input, payload

**Sample Dataset**:
The default dataset kept on the server, used when a request supplies no dataset at all; it never changes as a result of a request.
_Avoid_: Default data, fixtures

### Assignment

**Eligible**:
An employee is eligible for a task when the employee's skill level is greater than or equal to the task's required skill level.

**Assignment**:
The choice of exactly one eligible employee for every task.
_Avoid_: Allocation, schedule

**Infeasible**:
An instance where at least one task has no eligible employee, so no assignment exists.

**Load**:
The sum of the durations of all tasks assigned to one employee.
_Avoid_: Workload, assigned hours

**Task Cost**:
The assigned employee's hourly rate times the task's duration.

**Total Cost**:
The sum of the task costs of all tasks.
_Avoid_: Price, total price

**Makespan**:
The largest load across all employees: the moment the last employee finishes, given everyone starts at t = 0 and works in parallel.
_Avoid_: Completion time, total time

**Busy Employee**:
An employee whose load, in a given solution, is greater than zero.
_Avoid_: Active employee, employee with assigned work

**Idle Employee**:
An employee whose load, in a given solution, is zero.

**Bottleneck Employee**:
An employee whose load, in a given solution, equals the makespan; a solution can have several.
_Avoid_: Critical employee, busiest employee

**Total Hours**:
The sum of the durations of all tasks; fixed by the input and identical for every assignment.
_Avoid_: Makespan, total duration

**Variant**:
The objective an assignment is optimised for: either the Cost variant (lowest total cost) or the Makespan variant (earliest completion).
_Avoid_: Mode, strategy

**Solution**:
The result of one variant for one dataset: its assignment, total cost, makespan and every employee's load.
_Avoid_: Result, answer, plan

**Lower Bound**:
A makespan that no assignment of the dataset can beat; a solution whose makespan equals it is proven optimal.
