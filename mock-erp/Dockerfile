FROM php:8.2-cli-alpine

WORKDIR /app

COPY server.php /app/server.php

ENV MM_ERP_STORAGE=/data/stock.json
ENV MM_ERP_FAILURE_RATE=0.05

RUN mkdir -p /data

EXPOSE 8080

CMD ["php", "-S", "0.0.0.0:8080", "/app/server.php"]
