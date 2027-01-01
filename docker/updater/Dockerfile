# The update helper. Published next to the application as <version>-updater, see README ("Updates per Knopf").
FROM mikefarah/yq:4 AS yq

FROM docker:29-cli
ARG VERSION
LABEL org.opencontainers.image.title="Open Datenschutzcenter Updater" \
    org.opencontainers.image.license="AGPLv3" \
    org.opencontainers.image.source="https://github.com/open-datenschutzcenter/open-datenschutzcenter"
COPY --from=yq /usr/bin/yq /usr/local/bin/yq
COPY updater.sh /usr/local/bin/updater
RUN chmod 755 /usr/local/bin/updater
ENV ODC_UPDATER_VERSION=${VERSION}
ENTRYPOINT ["/usr/local/bin/updater"]
CMD ["einrichten"]
