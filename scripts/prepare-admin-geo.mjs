import { copyFileSync, mkdirSync } from 'node:fs'

// Offline, CC0 country lookup. Keep the data outside the public directory.
mkdirSync('resources/geo', { recursive: true })
copyFileSync('node_modules/@ip-location-db/geo-whois-asn-country-mmdb/geo-whois-asn-country.mmdb', 'resources/geo/country.mmdb')
