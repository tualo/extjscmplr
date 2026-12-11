# extjscmplr
Compile JS

Web requests use the authenticated session's client for compilation and asset
delivery (`ext-build/<client>` and `ext-cache/<client>`). Requests without a
login use `default`. The `compile` CLI command uses `default` unless a client
is selected with `--client`.
