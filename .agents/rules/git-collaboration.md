# Git Collaboration Rule

- Before making any code or file changes in this workspace, ALWAYS run `git pull` first to ensure the local repository is up to date with the remote (`origin/main`) and includes the latest changes from collaborators.
- If `git pull` fails due to local uncommitted changes or merge conflicts, inform the user immediately before proceeding.
- After finishing changes the user requested, commit and push them to `main` without asking for permission first. Stage only the files for that task and write a clear commit message.
- A push to `main` goes live on production and runs new migrations (see `CONTRIBUTING.md`), so run the tests first and push only if everything passes.
- To push: run `git fetch`; if `origin/main` has no new commits, run `git push origin main`. If it does, run `git pull --rebase`, re-test, and push only if everything passes. On conflict or failing tests, stop and inform the user. Never force push.
- After pushing, check that the GitHub Actions run is green and report the result.
