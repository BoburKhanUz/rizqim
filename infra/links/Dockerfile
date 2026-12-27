# links.rizqim.uz (infra/links): static pages built by build.mjs, served by a non-root nginx (uid 101) on 8080.
# The build fails without ANDROID_CERT_SHA256 unless LINKS_TEST_MODE=1.
FROM node:22-alpine AS build
ARG ANDROID_CERT_SHA256=
ARG ANDROID_PACKAGE=
ARG MINIAPP_URL=
ARG LINKS_TEST_MODE=
WORKDIR /src
COPY build.mjs nginx.conf ./
COPY site/ site/
RUN node build.mjs /out

FROM nginxinc/nginx-unprivileged:1.30.6-alpine3.24
COPY --from=build /out/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /out/site/ /usr/share/nginx/html/

EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD wget -q -O /dev/null http://127.0.0.1:8080/healthz || exit 1
CMD ["nginx", "-g", "daemon off;"]
