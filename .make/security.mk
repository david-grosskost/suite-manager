# security: known vulnerabilities of the dependencies and of the production image.

SECURITY_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

.PHONY: security@deps security@image

security@deps:
	@$(SECURITY_SCRIPTS)/security/deps.sh

security@image:
	@IMAGE="$(IMAGE)" $(SECURITY_SCRIPTS)/security/image.sh
