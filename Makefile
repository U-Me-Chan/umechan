include .env

# Число параллельных воркеров обходов filestore (hashing/миниатюры — CPU/IO-bound).
# Переопределяется через .env или аргументом: make chan-backfill-file-meta FILESTORE_WORKERS=8
FILESTORE_WORKERS ?= 4

production:
	docker compose --profile $(TARGET) up --build -d
	docker exec umechan-db /bin/sh -c "mysql -u${MYSQL_USERNAME} -p${MYSQL_PASSWORD} -e 'CREATE DATABASE IF NOT EXISTS ${MYSQL_CHAN_DATABASE}'"
ifeq ($(TARGET),production)
	docker exec umechan-db /bin/sh -c "mysql -u${MYSQL_USERNAME} -p${MYSQL_PASSWORD} -e 'CREATE DATABASE IF NOT EXISTS ${MYSQL_RADIO_DATABASE}'"
	docker restart umechan-migrations
endif
down:
	docker compose --profile $(TARGET) down

development:
	docker compose -f docker-compose.yml -f docker-compose.dev.yml --profile $(TARGET) up --build -d
	$(MAKE) generate-frontend-env
	docker exec umechan-db /bin/sh -c "mysql -u${MYSQL_USERNAME} -p${MYSQL_PASSWORD} -e 'DROP DATABASE IF EXISTS ${MYSQL_CHAN_DATABASE}'"
	docker exec umechan-db /bin/sh -c "mysql -u${MYSQL_USERNAME} -p${MYSQL_PASSWORD} -e 'CREATE DATABASE ${MYSQL_CHAN_DATABASE}'"
	docker restart umechan-migrations && sleep 1s
	$(MAKE) chan-create-board tag=b name=Bred

generate-frontend-env:
	echo "VITE_API_URL=${API_URL}" > frontend/.env.dev
	echo "VITE_FILESTORE_URL=${FILESTORE_URL}" >> frontend/.env.dev
	echo "VITE_ICECAST_URL=${ICECAST_URL}" >> frontend/.env.dev
	echo "VITE_BASE_URL=${BASE_URL}" >> frontend/.env.dev
	echo "VITE_DEFAULT_POSTER=${DEFAULT_NAME}" >> frontend/.env.dev
	echo "VITE_MAX_FILESIZE=${MAX_FILESIZE}" >> frontend/.env.dev

restore-chan-database-from-dump:
	docker exec umechan-db /bin/sh -c "mysql -u${MYSQL_USERNAME} -p${MYSQL_PASSWORD} ${MYSQL_CHAN_DATABASE} < /tmp/dumps/$(DTBS_DUMP_PATH)"
restore-chan-database-from-epds-dump:
	docker exec umechan-api php index.php posts:restore-from-epds-dump $(timestamp)

chan-set-sticky-thread:
	docker exec umechan-api php index.php posts:set-sticky-thread $(thread_id)
chan-unset-sticky-thread:
	docker exec umechan-api php index.php posts:unset-sticky-thread $(thread_id)
chan-set-blocked-thread:
	docker exec umechan-api php index.php posts:set-blocked-thread $(thread_id)
chan-unset-blocked-thread:
	docker exec umechan-api php index.php posts:unset-blocked-thread $(thread_id)
chan-create-board:
	docker exec umechan-api php index.php boards:create $(tag) $(name)
chan-set-public-board:
	docker exec umechan-api php index.php boards:set-public $(tag)
chan-unset-public-board:
	docker exec umechan-api php index.php boards:unset-public $(tag)
# Обход запускается FILESTORE_WORKERS процессами в контейнере: каждый получает
# свою долю файлов (--workers/--worker), пересечений нет; wait по pid каждого
# воркера: в код возврата make уходит код самого старшего падения — по нему
# видно, чем именно умер воркер (255 — фатальная ошибка PHP, 137 — SIGKILL)
chan-rebuild-thumbnails:
	@pids=""; \
	for i in $$(seq 0 $$(( $(FILESTORE_WORKERS) - 1 ))); do \
		docker exec umechan-filestore php index.php files:rebuild-thumbnails $(latest_number) --workers=$(FILESTORE_WORKERS) --worker=$$i & \
		pids="$$pids $$!"; \
	done; \
	status=0; \
	for pid in $$pids; do \
		wait $$pid; \
		code=$$?; \
		if [ $$code -gt $$status ]; then status=$$code; fi; \
	done; \
	exit $$status

chan-backfill-file-meta:
	@pids=""; \
	for i in $$(seq 0 $$(( $(FILESTORE_WORKERS) - 1 ))); do \
		docker exec umechan-filestore php index.php files:backfill-meta --workers=$(FILESTORE_WORKERS) --worker=$$i & \
		pids="$$pids $$!"; \
	done; \
	status=0; \
	for pid in $$pids; do \
		wait $$pid; \
		code=$$?; \
		if [ $$code -gt $$status ]; then status=$$code; fi; \
	done; \
	exit $$status

chan-backup-filestore:
	bash ./scripts/backup_filestore.sh
chan-backup-database:
	bash ./scripts/backup_database.sh
radio-backup-music:
	bash ./scripts/backup_music.sh

filestore-check-method-order:
	cd chan-filestore && php tools/check-method-order.php
