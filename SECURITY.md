# Security

The public preview of Inventory Automation is maintained on `main`. Historical imports and reconstructed patches are provided for comparison. Apply fixes to the current version and test in isolation before rollout.

Do not post production logs, authentication data, internal hostnames, user records, camera paths or inventory exports to issues. Use a private security advisory when enabled, or arrange a private channel with the maintainer first. Include the affected version, required privileges, expected behavior and a minimal example using synthetic data.

Use approved inventory scope and read-only SNMP credentials. Disable scheduled profiles before maintenance. Uninstall removes the automatic action and the profiles table. Back up profiles first.
