#!/bin/sh
# Runs WordPress's due scheduled events every 30 seconds, as a server's system cron would. The site itself has
# DISABLE_WP_CRON set: its own loopback requests cannot reach localhost:8640 from inside the container.
#
# While /tmp/alder-finch-cron-paused exists nothing runs: the browser tests create it, so a send from an earlier
# test can never land in the middle of a later one, and they run the due events themselves.
set -u

paused=/tmp/alder-finch-cron-paused

while :; do
	if [ ! -e "$paused" ] && wp core is-installed 2>/dev/null; then
		wp cron event run --due-now --quiet || echo "wp cron event run failed; trying again in 30 seconds." >&2
	fi
	sleep 30
done
