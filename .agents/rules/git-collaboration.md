# Git Collaboration Rule

- Before making any code or file changes in this workspace, ALWAYS run `git pull` first to ensure the local repository is up to date with the remote (`origin/main`) and includes the latest changes from collaborators.
- If `git pull` fails due to local uncommitted changes or merge conflicts, inform the user immediately before proceeding.
- After finishing code or file changes requested by the user, leave them uncommitted on the current branch and report what changed. Do NOT commit, create branches, or push on your own. Only commit when the user explicitly asks; then stage only the files for that task and commit with a clear message.
- Ask before pushing: when the work is finished and verified, report it and ask "Boleh push ke origin/main?", then stop and wait. Only a reply from the user AFTER that question counts as permission ("GAS" at the start of a task does not). Permission covers only the commits in that report.
- Once permitted, push immediately: run `git fetch`; if `origin/main` has no new commits, run `git push origin main`. If it does, run `git pull --rebase`, re-test, and push only if everything passes. On conflict or failing tests, stop and inform the user. Never force push.
