# Local test rig

A Docker Compose setup for running the poller on a development machine and checking a branch end to end.
It is a development harness only. It is not a supported way to deploy the poller and is not a Docker image
for customers; production installs use `setup.sh` on Ubuntu 24.04.

## What it runs

| Container | Address | Purpose |
|---|---|---|
| `poller` | `172.28.0.2` | Ubuntu 24.04 with the same packages `setup.sh` installs. The repository is bind-mounted, so it runs whatever branch is checked out. |
| `fake-device` | `172.28.0.10` | `snmpd` with the SNMP v2c community `public`. Answers ping and SNMP so there is something to poll. |

## Usage

```bash
docker compose -f dev/docker-compose.yml up -d --build
```

To test against an instance that is not under `sonar.software`, set the domain it lives under:

```bash
SONAR_DOMAIN_SUFFIX=example.test docker compose -f dev/docker-compose.yml up -d --build
```

The web UI is at `http://localhost:8080` (and `https://localhost:8443` with the self-signed certificate).

```bash
# Unit tests, on the same PHP version production uses
docker compose -f dev/docker-compose.yml exec poller vendor/bin/phpunit

# Poller output
docker compose -f dev/docker-compose.yml logs -f poller

# Restart the poller process after changing settings or code
docker compose -f dev/docker-compose.yml exec poller supervisorctl restart sonar_poller

# Stop everything
docker compose -f dev/docker-compose.yml down
```

## Polling the fake device from a Sonar instance

In the Sonar instance:

1. Add a poller under **Settings > Monitoring > Pollers** and copy its API key.
2. Assign a subnet that contains `172.28.0.10` to that poller.
3. Create a monitoring template with ICMP enabled and the SNMP v2c community `public`.
4. Give an inventory item the IP `172.28.0.10` and that monitoring template.

Then sign in to the poller UI, enter the instance and API key on the Settings tab, and restart the poller
process. A cycle runs every 60 seconds and is reported on the Logs tab.

## Smoke checklist

- Sign in to the web UI.
- Save settings.
- Add and delete a device credential.
- The Logs tab shows a completed cycle with results.
- The device's ICMP and SNMP data arrives in Sonar.
