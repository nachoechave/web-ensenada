#!/bin/sh
set -eu
a2enmod proxy proxy_fcgi >/dev/null
# Run the existing isolated preparation, then add the new vhost before Apache starts.
sed '$d' /source/tests/Production/setup.sh > /tmp/setup-with-api.sh
printf '\nphp /source/tests/ApiSubdomain/add-vhost.php\nexec apache2-foreground\n' >> /tmp/setup-with-api.sh
exec sh /tmp/setup-with-api.sh
