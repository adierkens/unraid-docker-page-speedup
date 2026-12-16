#!/bin/bash
set -eu
cd "$(dirname "$0")"
exec php lifecycle.php remove
