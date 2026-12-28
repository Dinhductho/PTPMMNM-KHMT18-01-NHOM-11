# Vercel & Cloud Container Runtime (PHP 8.3 + FastAPI + Faster-Whisper + FFmpeg)
FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive \
    PYTHONUNBUFFERED=1 \
    PIP_BREAK_SYSTEM_PACKAGES=1 \
    PORT=80 \
    PHP_CLI_SERVER_WORKERS=4 \
    WHISPER_MODEL_SIZE=base \
    SUBTITLE_DB_PATH=/app/database/subtitle_app.db \
    SUBTITLE_AUTH_STORE_PATH=/tmp/subtitle_users.json

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates \
    curl \
    ffmpeg \
    fontconfig \
    fonts-dejavu-core \
    fonts-noto-core \
    php8.3-cli \
    php8.3-curl \
    php8.3-common \
    php8.3-mbstring \
    python3 \
    python3-pip \
    python3-venv \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY python-api/requirements.txt /app/python-api/requirements.txt

RUN python3 -m venv /opt/venv \
    && /opt/venv/bin/pip install --no-cache-dir --upgrade pip \
    && /opt/venv/bin/pip install --no-cache-dir -r /app/python-api/requirements.txt

COPY python-api /app/python-api
COPY web-php /app/web-php
COPY docker/start.sh /app/start.sh

RUN mkdir -p /app/web-php/uploads /app/data /app/database /tmp/database \
    && chmod -R 777 /app/web-php/uploads /app/data /app/database /tmp/database \
    && sed -i 's/\r$//' /app/start.sh \
    && chmod +x /app/start.sh

EXPOSE 80

CMD ["/app/start.sh"]
