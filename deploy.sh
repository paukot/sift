#!/usr/bin/env bash
#
# Deploys Sift to another laptop over SSH. See DEPLOYMENT.md.
#
# Your committed branch is pushed straight to the laptop (no GitHub needed), then
# docker/remote-deploy.sh runs there.
#
# Usage:
#   ./deploy.sh [deploy] [--dry-run]   push, back up, build, restart
#   ./deploy.sh backup                 back up the database on the laptop
#   ./deploy.sh pull-backups           copy the laptop's backups to ./backups/
#   ./deploy.sh restore <file>         restore one of those backups on the laptop
#   ./deploy.sh status                 show the containers
#   ./deploy.sh logs                   follow the container logs
#
# Settings come from the environment or .deploy.env (see .deploy.env.example).

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

die() {
    printf 'deploy: %s\n' "$*" >&2
    exit 1
}

info() {
    printf '==> %s\n' "$*"
}

usage() {
    sed -n '/^# Usage:/,/^# Settings/{s/^# \{0,1\}//;p}' "${BASH_SOURCE[0]}"
}

# Reads DEPLOY_* lines without executing the file. The environment wins.
load_config_file() {
    local line key value
    [[ -f .deploy.env ]] || return 0

    while IFS= read -r line || [[ -n $line ]]; do
        [[ $line =~ ^[[:space:]]*(#|$) ]] && continue
        [[ $line =~ ^[[:space:]]*(DEPLOY_[A-Z_]+)=(.*[^[:space:]])?[[:space:]]*$ ]] || die ".deploy.env: expected DEPLOY_NAME=value, got: $line"
        key=${BASH_REMATCH[1]}
        value=${BASH_REMATCH[2]}
        value=${value#\"}
        value=${value%\"}
        if [[ -z ${!key:-} ]]; then
            printf -v "$key" '%s' "$value"
        fi
    done <.deploy.env
}

dry_run=0
positional=()

while (($#)); do
    case $1 in
        --dry-run) dry_run=1 ;;
        -h | --help)
            usage
            exit 0
            ;;
        -*) die "unknown option: $1 (see --help)" ;;
        *) positional+=("$1") ;;
    esac
    shift
done

command_name=${positional[0]:-deploy}

load_config_file

DEPLOY_HOST=${DEPLOY_HOST:-}
DEPLOY_USER=${DEPLOY_USER:-$(id -un)}
DEPLOY_SSH_PORT=${DEPLOY_SSH_PORT:-22}
DEPLOY_SSH_KEY=${DEPLOY_SSH_KEY:-}
DEPLOY_PATH=${DEPLOY_PATH:-sift}
DEPLOY_BRANCH=${DEPLOY_BRANCH:-$(git rev-parse --abbrev-ref HEAD)}
DEPLOY_APP_URL=${DEPLOY_APP_URL:-}
DEPLOY_SSH_KEY=${DEPLOY_SSH_KEY/#\~/$HOME}

# These end up inside remote shell commands, so only plain characters are accepted.
[[ -n $DEPLOY_HOST ]] || die 'DEPLOY_HOST is not set (put it in .deploy.env, see .deploy.env.example)'
[[ $DEPLOY_HOST =~ ^[A-Za-z0-9._-]+$ ]] || die "DEPLOY_HOST contains unsupported characters: $DEPLOY_HOST"
[[ $DEPLOY_USER =~ ^[A-Za-z_][A-Za-z0-9._-]*$ ]] || die "DEPLOY_USER is not a valid user name: $DEPLOY_USER"
[[ $DEPLOY_SSH_PORT =~ ^[0-9]{1,5}$ ]] || die "DEPLOY_SSH_PORT must be a number: $DEPLOY_SSH_PORT"
[[ $DEPLOY_PATH =~ ^/?[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$ && $DEPLOY_PATH != *..* ]] \
    || die "DEPLOY_PATH may only use letters, digits and ._/- : $DEPLOY_PATH"
[[ $DEPLOY_BRANCH =~ ^[A-Za-z0-9][A-Za-z0-9._/-]*$ ]] || die "DEPLOY_BRANCH is not a valid branch name: $DEPLOY_BRANCH"
[[ -z $DEPLOY_APP_URL || $DEPLOY_APP_URL =~ ^https://[A-Za-z0-9._:-]+/?$ ]] \
    || die "DEPLOY_APP_URL must look like https://host : $DEPLOY_APP_URL"
[[ -z $DEPLOY_SSH_KEY || ( -r $DEPLOY_SSH_KEY && $DEPLOY_SSH_KEY != *[[:space:]]* ) ]] \
    || die "DEPLOY_SSH_KEY is not a readable path without spaces: $DEPLOY_SSH_KEY"

SSH_OPTS=(-p "$DEPLOY_SSH_PORT" -o ConnectTimeout=10)
git_ssh=ssh
if [[ -n $DEPLOY_SSH_KEY ]]; then
    SSH_OPTS+=(-i "$DEPLOY_SSH_KEY")
    git_ssh+=" -i $DEPLOY_SSH_KEY"
fi
SSH_TARGET="$DEPLOY_USER@$DEPLOY_HOST"

close_connection() {
    ssh "${SSH_OPTS[@]}" -O exit "$SSH_TARGET" 2>/dev/null || true
    rm -rf "$control_dir"
}

# Every step, git push included, shares one connection, so with password login
# the password is typed once per run.
if ((!dry_run)); then
    control_dir=$(mktemp -d "${XDG_RUNTIME_DIR:-/tmp}/sift-deploy.XXXXXX")
    control_opts=(-o ControlMaster=auto -o "ControlPath=$control_dir/%C" -o ControlPersist=60)
    SSH_OPTS+=("${control_opts[@]}")
    git_ssh+=" ${control_opts[*]}"
    trap close_connection EXIT
fi
export GIT_SSH_COMMAND=$git_ssh

# Runs a command, or only prints it under --dry-run.
run() {
    if ((dry_run)); then
        printf '[dry-run]'
        printf ' %q' "$@"
        printf '\n'
    else
        "$@"
    fi
}

# Runs a shell command on the laptop inside the checkout.
remote() {
    local tty_flag=()
    if [[ $1 == -t ]]; then
        tty_flag=(-t)
        shift
    fi
    run ssh "${tty_flag[@]}" "${SSH_OPTS[@]}" "$SSH_TARGET" "cd '$DEPLOY_PATH' && $1"
}

# Sends the branch to a ref that is never checked out by name, then detaches onto it.
push_code() {
    local url_path=$DEPLOY_PATH
    [[ $url_path == /* ]] || url_path="/~/$url_path"

    git rev-parse --verify --quiet "$DEPLOY_BRANCH^{commit}" >/dev/null || die "no such branch here: $DEPLOY_BRANCH"
    if [[ -n $(git status --porcelain) ]]; then
        info 'Note: you have uncommitted changes. Only committed code is deployed.'
    fi

    info "Sending $DEPLOY_BRANCH ($(git log -1 --format='%h %s' "$DEPLOY_BRANCH")) to $SSH_TARGET:$DEPLOY_PATH"
    run ssh "${SSH_OPTS[@]}" "$SSH_TARGET" "[ -d '$DEPLOY_PATH/.git' ] || git init -q '$DEPLOY_PATH'"
    run git push --force --quiet "ssh://$SSH_TARGET:$DEPLOY_SSH_PORT$url_path" "$DEPLOY_BRANCH:refs/deploy/head"
    remote 'git checkout -q -f --detach refs/deploy/head'
}

case $command_name in
    deploy)
        push_code
        app_url_arg=
        [[ -z $DEPLOY_APP_URL ]] || app_url_arg=" --app-url '${DEPLOY_APP_URL%/}'"
        remote "bash docker/remote-deploy.sh deploy$app_url_arg"
        if ((dry_run)); then
            info 'Dry run finished, nothing was changed'
        else
            info "Deployed to $DEPLOY_HOST"
        fi
        ;;
    backup) remote 'bash docker/remote-deploy.sh backup' ;;
    pull-backups)
        if ((dry_run)); then
            remote 'bash docker/remote-deploy.sh export-backups'
        else
            umask 077
            mkdir -p backups
            remote 'bash docker/remote-deploy.sh export-backups' | tar -xf - -C backups
            info 'Backups are in ./backups/'
        fi
        ;;
    restore)
        file=${positional[1]:-}
        file=${file##*/}
        [[ $file =~ ^sift-[0-9]{8}-[0-9]{6}-[a-z0-9]{4}\.dump\.enc$ ]] \
            || die 'usage: ./deploy.sh restore sift-YYYYMMDD-HHMMSS-xxxx.dump.enc  (see ./deploy.sh backup)'
        remote "bash docker/remote-deploy.sh restore $file"
        ;;
    status) remote 'bash docker/remote-deploy.sh status' ;;
    logs) remote -t 'bash docker/remote-deploy.sh logs' ;;
    *) die "unknown command: $command_name (see --help)" ;;
esac
