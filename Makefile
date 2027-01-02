include .env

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
chan-rebuild-thumbnails:
	docker exec umechan-filestore php index.php files:rebuild-thumbnails $(latest_number)
chan-backfill-file-meta:
	docker exec umechan-filestore php index.php files:backfill-meta

chan-backup-filestore:
	bash ./scripts/backup_filestore.sh
chan-backup-database:
	bash ./scripts/backup_database.sh
radio-backup-music:
	bash ./scripts/backup_music.sh

filestore-check-method-order:
	cd chan-filestore && php tools/check-method-order.php
