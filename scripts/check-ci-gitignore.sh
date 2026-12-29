#!/usr/bin/env bash
set -eu
stage="${1:?Missing checkpoint name}"
printf '\n=== .gitignore checkpoint: %s ===\n' "$stage"
git diff --exit-code HEAD -- .gitignore
git diff --exit-code -- .gitignore
git diff --cached --exit-code -- .gitignore
printf '.gitignore unchanged.\n'
