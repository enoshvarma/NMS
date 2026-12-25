# Ahuva NMS bundled data

`oui.tsv.gz`: MAC address prefix (OUI, MA-L) to vendor list, so device brands
can be shown on servers without internet access and right after installation.
Generated from the IEEE public OUI registry as distributed in the `netaddr`
Python package (BSD license). Format: `<6 hex digits><TAB><vendor>` per line.

It is only imported when the vendor table is empty or nearly empty
(`lnms ahuva:import-ouis`); the weekly `maintenance:fetch-ouis` download
keeps the list current when the server has internet access.
