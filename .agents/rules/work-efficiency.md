# Work Efficiency Rule

Keep token use and turn count low without skipping required checks.

**Read only what you need**
1. Search first (Grep/Glob), then read only the relevant part (offset/limit). Do not read a large file in full when you need one function.
2. Do not re-read a file already read in this session unless it has changed.
3. Do not scan the whole workspace; start from `README.md` or the relevant doc.

**Do only what you need**
4. Run independent commands and searches together in one step.
5. Use subagents only for very broad searches; do small tasks directly.
6. Change files with small edits, not full rewrites.
7. When a command fails, find the cause first; do not retry it the same way.
8. Trim long output (build, logs, tests) to what matters: error lines or the last ~30 lines.

**Test only what you need**
9. While working, run the smallest check that proves the change works. Run the full test suite once at the end, before saying "done".

**Across sessions**
10. Record important facts that are hard to find again (where a system lives, design decisions) in memory or docs so the next session does not search again.
