#!/usr/bin/env bash
# Integrate the configured GitHub branch as the checkout owner.
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
cd -- "$root"

fail() {
    printf '{"success":false,"message":"%s"}\n' "$1"
    exit 1
}

repo="$(php -r '$platform = require "platform.php"; echo $platform["update_repo"] ?? "";')"
branch="$(php -r '$platform = require "platform.php"; echo $platform["update_branch"] ?? "";')"
[[ "$repo" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ && "$branch" =~ ^[A-Za-z0-9][A-Za-z0-9/_-]*$ ]] ||
    fail 'The GitHub repository or branch is missing from platform.php.'

export GIT_TERMINAL_PROMPT=0
git_dir="$(git rev-parse --absolute-git-dir)" || fail 'The Nucleus checkout is unavailable.'
exec 9>"$git_dir/nucleus-update.lock"
flock -n 9 || fail 'A GitHub update is already running.'

git symbolic-ref --quiet HEAD >/dev/null || fail 'The Nucleus checkout needs an active branch.'
changes="$(git status --porcelain --untracked-files=no)" || fail 'Could not inspect the Nucleus checkout.'
if [[ -n "$changes" ]] ||
   [[ -e "$(git rev-parse --git-path MERGE_HEAD)" || -e "$(git rev-parse --git-path rebase-merge)" ||
      -e "$(git rev-parse --git-path rebase-apply)" || -e "$(git rev-parse --git-path CHERRY_PICK_HEAD)" ||
      -e "$(git rev-parse --git-path REVERT_HEAD)" ]]; then
    fail 'Finish the in-progress Git operation or commit your tracked edits before updating.'
fi

previous="$(git rev-parse HEAD)"
git -c http.sslVerify=true -c credential.helper= fetch --no-tags --no-write-fetch-head "https://github.com/$repo.git" "+refs/heads/$branch:refs/nucleus/github-update" >&2 ||
    fail 'Could not fetch the configured GitHub branch.'
upstream="$(git rev-parse refs/nucleus/github-update)"

if git merge-base --is-ancestor "$upstream" HEAD; then
    printf '{"success":true,"changed":false,"commit":"%s","message":"This checkout already includes the latest GitHub commit."}\n' "$upstream"
    exit
fi

if ! git -c core.hooksPath=/dev/null -c rerere.enabled=false merge --no-edit --no-autostash --no-overwrite-ignore "$upstream" >&2; then
    if [[ -e "$(git rev-parse --git-path MERGE_HEAD)" ]] && ! git merge --abort >&2; then
        fail 'The update stopped at a conflict and Git could not abort. Review the checkout before retrying.'
    fi
    fail 'GitHub changes could not be merged safely. Review the update service log for details.'
fi

current="$(git rev-parse HEAD)"
if [[ "$previous" == "$current" ]] || ! git merge-base --is-ancestor "$upstream" HEAD; then
    fail 'Git did not confirm that the update was applied.'
fi

printf '{"success":true,"changed":true,"commit":"%s","message":"GitHub changes installed."}\n' "$upstream"
