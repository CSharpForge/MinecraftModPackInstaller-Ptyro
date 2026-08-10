# syntax=docker/dockerfile:1
FROM golang:1.23 AS build
WORKDIR /src
COPY go.mod ./
COPY cmd ./cmd
COPY internal ./internal
RUN CGO_ENABLED=0 GOOS=linux go build -o /out/proxyd ./cmd/proxyd

FROM gcr.io/distroless/static-debian12
COPY --from=build /out/proxyd /proxyd
EXPOSE 8090
ENTRYPOINT ["/proxyd"]
