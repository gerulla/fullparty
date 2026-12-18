<?php

// Local CLI only. Keep the signing key in memory and persist only the IP-specific
// server key and the public certificates. Nothing is installed in a trust store.
if (PHP_SAPI !== 'cli' || ! filter_var($argv[1] ?? null, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
    exit(1);
}
$ip = $argv[1];
$directory = __DIR__.'/../storage/app/private/lan-https/'.$ip;
$authority = $directory.'/FullParty-LAN-CA.crt';
$certificate = $directory.'/server.pem';
$key = $directory.'/server-key.pem';
if (is_file($certificate) && is_file($key) && is_file($authority)) {
    $details = openssl_x509_parse(file_get_contents($certificate));
    if ($details && $details['validTo_time_t'] > time() + 86400) {
        exit(0);
    }
}
if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
    throw new RuntimeException('Could not create the LAN certificate directory.');
}

$config = $directory.'/openssl.cnf';
file_put_contents($config, <<<INI
[req]
distinguished_name = dn
[dn]
[ca]
basicConstraints = critical,CA:true,pathlen:0
keyUsage = critical,keyCertSign,cRLSign
subjectKeyIdentifier = hash
[server]
basicConstraints = critical,CA:false
keyUsage = critical,digitalSignature,keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = IP:$ip
authorityKeyIdentifier = keyid
INI);
$options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];
$caKey = openssl_pkey_new($options);
$caRequest = openssl_csr_new(['commonName' => 'FullParty LAN Preview '.$ip], $caKey, $options);
$ca = openssl_csr_sign($caRequest, null, $caKey, 365, $options + ['x509_extensions' => 'ca'], random_int(1, PHP_INT_MAX));
$serverKey = openssl_pkey_new($options);
$serverRequest = openssl_csr_new(['commonName' => $ip], $serverKey, $options);
$server = openssl_csr_sign($serverRequest, $ca, $caKey, 360, $options + ['x509_extensions' => 'server'], random_int(1, PHP_INT_MAX));
if (! $server || ! openssl_pkey_export_to_file($serverKey, $key, null, $options)
    || ! openssl_x509_export_to_file($server, $certificate) || ! openssl_x509_export_to_file($ca, $authority)) {
    throw new RuntimeException('Could not issue the LAN preview certificate.');
}
echo "New LAN certificate issued. Trust the public FullParty-LAN-CA.crt on the test phone.\n";
