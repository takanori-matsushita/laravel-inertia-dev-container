#!/usr/bin/env bash
# Runs as "sail" when the dev container is created (devcontainer.json: onCreateCommand).
# The Claude Code config volume mounts empty and root-owned on first use, and the
# native CLI binary's postinstall can fail to download during the feature's build
# step. Both fixes need root, so this relies on the common-utils feature granting
# "sail" passwordless sudo.
set -euo pipefail

sudo chown -R sail:sail /home/sail/.claude

if ! claude --version > /dev/null 2>&1; then
    sudo node "$(npm root -g)/@anthropic-ai/claude-code/install.cjs"
fi
