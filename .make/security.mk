# security: known vulnerabilities of the dependencies.

SECURITY_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

.PHONY: security@deps

security@deps:
	@$(SECURITY_SCRIPTS)/security/deps.sh
