FROM python:3.12-alpine
WORKDIR /app
COPY server.py /app/server.py
COPY .well-known /app/.well-known
ENV PYTHONDONTWRITEBYTECODE=1
EXPOSE 9090
CMD ["python3", "server.py", "--host", "0.0.0.0", "--port", "9090"]
