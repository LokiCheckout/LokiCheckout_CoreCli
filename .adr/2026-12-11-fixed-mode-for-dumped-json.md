# Write app/etc/loki-checkout.json with a fixed 0644 mode

- Date: 2026-12-11
- Status: Accepted

## Context
`LokiCheckout\CoreCli\Console\Command\DumpModulesCommand::execute()` writes `app/etc/loki-checkout.json` via a temporary file and an atomic rename. Magento's filesystem driver sets the renamed file to `0777 & ~umask()`, so the command afterwards changed the mode to `0666 & ~umask()` to remove the execute bits. With a umask of `0000` (common in containers and some deployment users) this still left the file world-writable. The Luma Tailwind/PostCSS build trusts the module paths in this file and includes CSS from them, so any local user able to rewrite the file could influence the compiled storefront CSS or make the build read files outside the Magento root.

Simply dropping the permission change was considered, but then the file keeps the `0777 & ~umask()` mode from the rename and becomes executable as well.

## Decision
The mode is now always set to `0644` (`DumpModulesCommand::FILE_MODE`), independent of the umask: writable for the owner only, readable for everyone, never executable. A failure to change the mode remains a warning only.

## Consequences
- Backward compatibility: none; no method signatures changed.
- Behavior: `app/etc/loki-checkout.json` is no longer group-writable, even if the umask allows it.

## Upgrade notes
If a different user than the file owner needs to regenerate the file, run `bin/magento loki-checkout:modules:dump` as the file owner, or remove the file first (requires write access to `app/etc/`).
