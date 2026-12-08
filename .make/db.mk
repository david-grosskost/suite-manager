# db: the MariaDB database: migrations and demonstration data.

DB_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

.PHONY: db@migrate db@seed db@fresh

db@migrate:
	@$(DB_SCRIPTS)/db/migrate.sh

db@seed:
	@$(DB_SCRIPTS)/db/seed.sh

db@fresh:
	@$(DB_SCRIPTS)/db/fresh.sh
