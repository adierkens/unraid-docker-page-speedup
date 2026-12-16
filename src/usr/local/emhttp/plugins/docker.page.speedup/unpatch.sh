#!/bin/bash
set -eu
cd "$(dirname "$0")"
exec php "$PWD/lifecycle.php" remove
