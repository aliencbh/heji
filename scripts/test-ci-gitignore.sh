#!/usr/bin/env bash
set -eu
guard="$(cd "$(dirname "$0")" && pwd)/check-ci-gitignore.sh"
tmp="$(mktemp -d)"
trap 'rm -rf -- "$tmp"' EXIT
cd "$tmp"
git init -q
printf '/vendor/\n' > .gitignore
git add .gitignore
git -c user.name=Test -c user.email=test@example.invalid -c commit.gpgsign=false commit -qm fixture
bash "$guard" clean
printf '\n' >> .gitignore
if bash "$guard" unstaged; then
    echo "Expected unstaged change rejection" >&2
    exit 1
fi
git add .gitignore
if bash "$guard" staged; then
    echo "Expected staged change rejection" >&2
    exit 1
fi
git restore --worktree --source=HEAD .gitignore
if bash "$guard" staged-only; then
    echo "Expected staged-only change rejection" >&2
    exit 1
fi
git restore --staged .gitignore
bash "$guard" restored
echo "5 checkpoint tests passed."
