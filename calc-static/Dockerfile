# Static calculator: Vite build served by a plain static file server.
FROM node:22-alpine AS ui
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci
COPY index.html vite.config.ts tsconfig.json tsconfig.app.json ./
COPY public ./public
COPY src ./src
RUN npm run build

FROM python:3.12-alpine
WORKDIR /srv
COPY --from=ui /src/dist /srv
EXPOSE 8095
CMD ["python", "-m", "http.server", "8095", "--bind", "0.0.0.0"]
