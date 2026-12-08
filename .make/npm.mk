# npm: JavaScript dependencies and assets, npm run in the app image (no Node.js on the machine).

NPM_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

.PHONY: npm@install npm@build

npm@install:
	@$(NPM_SCRIPTS)/npm/install.sh

npm@build:
	@$(NPM_SCRIPTS)/npm/build.sh
