# Step format

This page records the design of a step in a sequence.

The property testing library builds a value before a run. The available actions are known only during the run.

1. Before the search, the law runs `given()` and `actions()` once, on its own law object. This gives the action names and input generators. No action and no check runs. `given()` therefore runs one time more than the number of runs.
2. A generated step holds a random order of all action names, and one value for each input of each action.
3. The run takes the first action in that order that is available. Each available action can be selected.
4. The first execution of a step fixes its action (the pin). Later executions of the same step run that action or skip the step. A shorter sequence keeps the pin of each step.
5. For `Gen::choice()` with a closure, the step holds a number. The first execution turns it into a position in the list and pins the position.

Shrinking removes steps and makes input values smaller (`Internal\Shrink`). When both find nothing more, it removes one step and adds or subtracts one of its integers on a later integer, within the bounds of that generator. The smaller forms of a pinned position are the earlier positions. A smaller form gets its own copy of the pin.
