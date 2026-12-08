# test: automated tests (Pest), run in the app image.

TEST_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

.PHONY: test@unit

test@unit:
	@$(TEST_SCRIPTS)/test/unit.sh
