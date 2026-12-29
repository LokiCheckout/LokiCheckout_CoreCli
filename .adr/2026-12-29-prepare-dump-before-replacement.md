# Prepare the module dump before replacement

- Date: 2026-12-29
- Status: Accepted
- Supersedes: `2026-12-11-fixed-mode-for-dumped-json.md`

## Context
`loki-checkout:modules:dump` writes `app/etc/loki-checkout.json` by replacing it with a temporary file. The command should prepare the replacement fully before publishing it.

## Decision
Set the intended permissions on the temporary file before renaming it. Use a scoped umask while writing and renaming, and restore the caller's umask when the operation finishes.

## Consequences
- The path, format, and intended permissions of the dump are unchanged.
- If setting permissions on the temporary file fails, the command returns a nonzero exit status and leaves the previous dump in place.
