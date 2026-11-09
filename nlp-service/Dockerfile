FROM python:3.12-slim
ENV PYTHONUNBUFFERED=1 PIP_NO_CACHE_DIR=1
RUN apt-get update && apt-get install -y --no-install-recommends tesseract-ocr && rm -rf /var/lib/apt/lists/*
WORKDIR /srv
COPY requirements.txt .
RUN pip install --extra-index-url https://download.pytorch.org/whl/cpu -r requirements.txt
COPY app ./app
RUN useradd -m app && mkdir -p storage && chown -R app /srv
USER app
EXPOSE 8001
# Only the API container may reach this port (it stays on the private compose network).
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8001"]
