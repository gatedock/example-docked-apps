# Example Docked Apps. `make up` is the one command that starts everything.
# COMPOSE is detected: docker compose, then nerdctl compose.

COMPOSE ?= $(shell \
	if [ -n "$$COMPOSE_CMD" ]; then echo "$$COMPOSE_CMD"; \
	elif command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then echo "docker compose"; \
	elif command -v nerdctl >/dev/null 2>&1 && nerdctl compose version >/dev/null 2>&1; then echo "nerdctl compose"; \
	else echo ""; fi)

.PHONY: up down logs app check help

help:
	@echo "make up              Start GateDock and every example Docked App"
	@echo "make down            Stop the stack"
	@echo "make logs            Follow Compose logs"
	@echo "make app APP=<name>  Run one example on the host (calc-static, calc-react, calc-php, calc-api, sandbox, verify-php)"
	@echo "make check           Fetch each example metadata document and validate it"

up:
	@if [ -z "$(COMPOSE)" ]; then echo "neither docker compose nor nerdctl compose found; set COMPOSE_CMD" >&2; exit 1; fi
	@if [ -n "$${GATEDOCK_SRC:-}" ]; then \
	  echo "Building GateDock from $$GATEDOCK_SRC"; \
	  docker build -t "$${GATEDOCK_IMAGE:-ghcr.io/gatedock/gatedock:edge}" "$$GATEDOCK_SRC" \
	    || nerdctl build -t "$${GATEDOCK_IMAGE:-ghcr.io/gatedock/gatedock:edge}" "$$GATEDOCK_SRC"; \
	fi
	@echo "Using: $(COMPOSE)"
	$(COMPOSE) up --build

down:
	@if [ -z "$(COMPOSE)" ]; then echo "neither docker compose nor nerdctl compose found; set COMPOSE_CMD" >&2; exit 1; fi
	$(COMPOSE) down

logs:
	@if [ -z "$(COMPOSE)" ]; then echo "neither docker compose nor nerdctl compose found; set COMPOSE_CMD" >&2; exit 1; fi
	$(COMPOSE) logs -f

app:
	@if [ -z "$(APP)" ]; then echo "usage: make app APP=calc-static|calc-react|calc-php|calc-api|sandbox|verify-php" >&2; exit 1; fi
	./scripts/run-app.sh "$(APP)"

check:
	./scripts/check-metadata.sh
