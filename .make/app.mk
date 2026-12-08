# app: the suite-manager's containers (app, queue, db; in local: vite, mailpit).

APP_SCRIPTS := $(patsubst %/,%,$(dir $(lastword $(MAKEFILE_LIST))))/scripts

# Defaults to .env, then local. Override: make app@start APP_ENV=production
APP_ENV ?=
# Service followed by app@logs: make app@logs SERVICE=queue (default: all)
SERVICE ?=
# Arguments of app@artisan: make app@artisan ARGS="route:list"
ARGS ?=
export APP_ENV SERVICE ARGS

.PHONY: app@check app@install app@start app@stop app@restart app@status app@logs app@shell app@artisan app@update

app@check:
	@$(APP_SCRIPTS)/app/check.sh

app@install:
	@$(APP_SCRIPTS)/app/install.sh

app@start:
	@$(APP_SCRIPTS)/app/start.sh

app@stop:
	@$(APP_SCRIPTS)/app/stop.sh

app@restart:
	@$(APP_SCRIPTS)/app/restart.sh

app@status:
	@$(APP_SCRIPTS)/app/status.sh

app@logs:
	@$(APP_SCRIPTS)/app/logs.sh

app@shell:
	@$(APP_SCRIPTS)/app/shell.sh

app@artisan:
	@$(APP_SCRIPTS)/app/artisan.sh

app@update:
	@$(APP_SCRIPTS)/app/update.sh
