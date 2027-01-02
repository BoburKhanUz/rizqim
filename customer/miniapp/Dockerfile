# The build context is the REPOSITORY ROOT (docker-compose.yml: context ".", dockerfile customer/miniapp/Dockerfile),
# because the app links shared packages from packages/ts/ (package.json: file: dependencies on ui, staff and api-client).
# Which files enter the context: customer/miniapp/Dockerfile.dockerignore.

# Node 22 LTS, as CI: the locked vitest 5 needs Node ^22.12 (npm ci warns on Node 20)
FROM node:22-alpine AS build
# Same layout as in the repository, so the relative file: link resolves
WORKDIR /app/customer/miniapp

# The UI and staff packages ship TypeScript source: nothing to build
COPY packages/ts/ui /app/packages/ts/ui
COPY packages/ts/staff /app/packages/ts/staff

# The API client is compiled to dist/ (its package.json "main"); the staff package builds on it
WORKDIR /app/packages/ts/api-client
COPY packages/ts/api-client/package.json packages/ts/api-client/package-lock.json ./
RUN npm ci
COPY packages/ts/api-client ./
RUN npm run build

WORKDIR /app/customer/miniapp
COPY customer/miniapp/package.json customer/miniapp/package-lock.json ./
# puppeteer (devDependency of the manual test-browser.js script only) would download Chrome during install
RUN PUPPETEER_SKIP_DOWNLOAD=1 npm ci

# `tsc -b` checks the tests too, and they read the server's own answers from here; nothing of it enters the bundle
COPY packages/api-spec/fixtures/customer /app/packages/api-spec/fixtures/customer
COPY packages/api-spec/fixtures/customer-requests.json /app/packages/api-spec/fixtures/
COPY packages/api-spec/fixtures/agents /app/packages/api-spec/fixtures/agents
COPY customer/miniapp ./

ARG VITE_BOT_USERNAME=rizqimbot
# RIZQIM Agents (/agents/): brauzerda ochilsa shu botga yo'naltiradi
ARG VITE_AGENTS_BOT_USERNAME=RizqimAgentBot
ARG VITE_API_URL=/api/v1
# Bo'sh bo'lsa ilova OpenStreetMap'ning ochiq tile serverini ishlatadi (faqat ishlab chiqish va kam trafik uchun)
ARG VITE_MAP_TILE_URL=
ARG VITE_MAP_ATTRIBUTION=
# Sentry: bo'sh DSN = o'chiq (SDK yuklanmaydi ham). docs/OPERATIONS.md
ARG VITE_SENTRY_DSN=
ARG VITE_SENTRY_ENVIRONMENT=production
ARG VITE_SENTRY_RELEASE=
ARG VITE_SENTRY_TRACES_SAMPLE_RATE=0
# Reverb (real-time buyurtma holatlari): REVERB_APP_KEY bilan bir xil kalit; bo'sh kalit = real-time o'chiq (ilova
# so'rov bilan yangilanadi). Bo'sh host = Mini App ochilgan domen; WebSocket shu origin'dagi /app/ orqali (docker/nginx.conf)
ARG VITE_REVERB_APP_KEY=
ARG VITE_REVERB_HOST=
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
# Hamkor web panel manzili: Mini App'da "Web panelda tahrirlash" havolasi shunga olib boradi (bo'sh = havolasiz matn)
ARG VITE_PARTNER_WEB_URL=
# Ochiq sayt (rizqim.uz): rozilik qatori va profildagi "Hujjatlar" /shartlar va /maxfiylik ga olib boradi (bo'sh = https://rizqim.uz)
ARG VITE_SITE_URL=https://rizqim.uz
# Foydalanish statistikasi o'z serverimizga (true = yoqilgan; bo'sh = o'chiq). customer/miniapp/README.md "Analitika"
ARG VITE_ANALYTICS_ENABLED=
ENV VITE_BOT_USERNAME=$VITE_BOT_USERNAME
ENV VITE_AGENTS_BOT_USERNAME=$VITE_AGENTS_BOT_USERNAME
ENV VITE_API_URL=$VITE_API_URL
ENV VITE_MAP_TILE_URL="$VITE_MAP_TILE_URL"
ENV VITE_MAP_ATTRIBUTION="$VITE_MAP_ATTRIBUTION"
ENV VITE_SENTRY_DSN="$VITE_SENTRY_DSN"
ENV VITE_SENTRY_ENVIRONMENT="$VITE_SENTRY_ENVIRONMENT"
ENV VITE_SENTRY_RELEASE="$VITE_SENTRY_RELEASE"
ENV VITE_SENTRY_TRACES_SAMPLE_RATE="$VITE_SENTRY_TRACES_SAMPLE_RATE"
ENV VITE_REVERB_APP_KEY="$VITE_REVERB_APP_KEY"
ENV VITE_REVERB_HOST="$VITE_REVERB_HOST"
ENV VITE_REVERB_PORT="$VITE_REVERB_PORT"
ENV VITE_REVERB_SCHEME="$VITE_REVERB_SCHEME"
ENV VITE_PARTNER_WEB_URL="$VITE_PARTNER_WEB_URL"
ENV VITE_SITE_URL="$VITE_SITE_URL"
ENV VITE_ANALYTICS_ENABLED="$VITE_ANALYTICS_ENABLED"

RUN npm run build && npm run build:agents

FROM nginx:1.27-alpine
COPY --from=build /app/customer/miniapp/dist /usr/share/nginx/html
COPY --from=build /app/customer/miniapp/dist-agents /usr/share/nginx/html/agents
COPY customer/miniapp/docker/nginx.conf /etc/nginx/conf.d/default.conf

EXPOSE 80
CMD ["nginx", "-g", "daemon off;"]
