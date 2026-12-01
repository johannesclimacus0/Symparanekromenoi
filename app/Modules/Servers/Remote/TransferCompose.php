<?php

declare(strict_types=1);

namespace App\Modules\Servers\Remote;

use App\Models\Server;
use App\Models\ServerCredential;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

final class TransferCompose
{
    public function handle(Server $server, string $workspaceUuid, string $deploymentUuid, string $compose): void
    {
        if (! Str::isUuid($workspaceUuid) || ! Str::isUuid($deploymentUuid)) {
            throw new RuntimeException('Invalid deployment destination.');
        }

        $credential = ServerCredential::query()->where('server_id', $server->getKey())->first();
        if (! $credential || ! $server->ssh_user || ! $server->ssh_host_key_fingerprint
            || ! preg_match('/^[a-z_][a-z0-9_-]{0,31}[$]?$/i', $server->ssh_user)
            || $server->ssh_port < 1 || $server->ssh_port > 65535) {
            throw new RuntimeException('SSH connection settings are incomplete or invalid.');
        }

        $address = $server->address;
        if (! filter_var($address, FILTER_VALIDATE_IP)) {
            if (! filter_var($address, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                throw new RuntimeException('Invalid server address.');
            }
            $records = dns_get_record($address, DNS_A);
            $address = $records[0]['ip'] ?? '';
        }
        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || preg_match('/^(0|127|169\.254|22[4-9]|23[0-9]|24[0-9]|25[0-5])\./', $address)) {
            throw new RuntimeException('Server address is not allowed.');
        }

        $directory = sys_get_temp_dir().'/deploynya-ssh-'.bin2hex(random_bytes(16));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Could not prepare SSH connection.');
        }

        try {
            $scan = new Process(['ssh-keyscan', '-T', '5', '-p', (string) $server->ssh_port, $address]);
            $scan->setTimeout(8)->run();
            $knownHosts = '';
            foreach (explode("\n", $scan->getOutput()) as $line) {
                $parts = preg_split('/\s+/', trim($line));
                if ($parts === false || count($parts) < 3 || str_starts_with($line, '#')) {
                    continue;
                }
                $key = base64_decode($parts[2], true);
                if ($key !== false && hash_equals($server->ssh_host_key_fingerprint, 'SHA256:'.rtrim(base64_encode(hash('sha256', $key, true)), '='))) {
                    $knownHosts .= $line."\n";
                }
            }
            if ($knownHosts === '') {
                throw new RuntimeException('SSH host key does not match the saved fingerprint.');
            }

            if (file_put_contents($directory.'/known_hosts', $knownHosts) === false
                || file_put_contents($directory.'/key', rtrim($credential->private_key, "\r\n")."\n") === false
                || ! chmod($directory.'/key', 0600)) {
                throw new RuntimeException('Could not prepare SSH connection.');
            }

            $path = '.local/share/deploynya/'.$workspaceUuid.'/'.$deploymentUuid;
            $command = 'umask 077; mkdir -p "$HOME/'.$path.'" && tmp=$(mktemp "$HOME/'.$path.'/.compose.XXXXXXXX") && trap \'rm -f "$tmp"\' EXIT && cat > "$tmp" && mv -f "$tmp" "$HOME/'.$path.'/compose.yaml"';
            $ssh = new Process([
                'ssh', '-F', '/dev/null', '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes',
                '-o', 'StrictHostKeyChecking=yes', '-o', 'UserKnownHostsFile='.$directory.'/known_hosts',
                '-o', 'GlobalKnownHostsFile=/dev/null', '-o', 'ConnectTimeout=5', '-i', $directory.'/key',
                '-p', (string) $server->ssh_port, '-l', $server->ssh_user, $address, $command,
            ]);
            $ssh->setInput($compose)->disableOutput()->setTimeout(20)->run();
            if (! $ssh->isSuccessful()) {
                throw new RuntimeException('SSH file transfer failed.');
            }
        } finally {
            @unlink($directory.'/key');
            @unlink($directory.'/known_hosts');
            @rmdir($directory);
        }
    }
}
