<?php

declare(strict_types=1);

namespace App\Modules\Servers\Remote;

use App\Models\Server;
use App\Models\ServerCredential;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class TransferCompose
{
    public function handle(Server $server, string $workspaceUuid, string $deploymentUuid, string $compose): void
    {
        if (! Str::isUuid($workspaceUuid) || ! Str::isUuid($deploymentUuid)) {
            throw new RemoteTransferException('Invalid deployment destination.');
        }

        $credential = ServerCredential::query()->where('server_id', $server->getKey())->first();
        if (! $credential || ! $server->ssh_user || ! $server->ssh_host_key_fingerprint
            || ! preg_match('/^[a-z_][a-z0-9_-]{0,31}[$]?$/i', $server->ssh_user)
            || $server->ssh_port < 1 || $server->ssh_port > 65535) {
            throw new RemoteTransferException('SSH user, port, host fingerprint, or private key is missing or invalid.');
        }

        $address = $server->address;
        if (! filter_var($address, FILTER_VALIDATE_IP)) {
            if (! filter_var($address, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                throw new RemoteTransferException('Invalid server address.');
            }
            $records = dns_get_record($address, DNS_A);
            $address = $records[0]['ip'] ?? '';
            if ($address === '') {
                throw new RemoteTransferException('Server hostname could not be resolved to an IPv4 address.');
            }
        }
        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || preg_match('/^(0|127|169\.254|22[4-9]|23[0-9]|24[0-9]|25[0-5])\./', $address)) {
            throw new RemoteTransferException('Server IPv4 address is not allowed.');
        }

        $directory = sys_get_temp_dir().'/Symparanekromenoi-ssh-'.bin2hex(random_bytes(16));
        if (! mkdir($directory, 0700)) {
            throw new RemoteTransferException('Could not prepare SSH connection.');
        }

        try {
            $scan = new Process(['ssh-keyscan', '-T', '5', '-p', (string) $server->ssh_port, $address]);
            try {
                $scan->setTimeout(8)->run();
            } catch (ProcessTimedOutException $exception) {
                throw new RemoteTransferException('SSH host key scan timed out. Check the address, port, and firewall.');
            }
            if (trim($scan->getOutput()) === '') {
                throw new RemoteTransferException('Could not reach the SSH server. Check the address, port, and firewall.');
            }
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
                throw new RemoteTransferException('SSH host key does not match the saved fingerprint.');
            }

            if (file_put_contents($directory.'/known_hosts', $knownHosts) === false
                || file_put_contents($directory.'/key', rtrim($credential->private_key, "\r\n")."\n") === false
                || ! chmod($directory.'/key', 0600)) {
                throw new RemoteTransferException('Could not prepare SSH connection.');
            }

            $path = '.local/share/Symparanekromenoi/'.$workspaceUuid.'/'.$deploymentUuid;
            $command = 'umask 077; mkdir -p "$HOME/'.$path.'" && tmp=$(mktemp "$HOME/'.$path.'/.compose.XXXXXXXX") && trap \'rm -f "$tmp"\' EXIT && cat > "$tmp" && mv -f "$tmp" "$HOME/'.$path.'/compose.yaml"';
            $ssh = new Process([
                'ssh', '-F', '/dev/null', '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes',
                '-o', 'StrictHostKeyChecking=yes', '-o', 'UserKnownHostsFile='.$directory.'/known_hosts',
                '-o', 'GlobalKnownHostsFile=/dev/null', '-o', 'ConnectTimeout=5', '-i', $directory.'/key',
                '-p', (string) $server->ssh_port, '-l', $server->ssh_user, $address, 'sh -c '.escapeshellarg($command),
            ]);
            try {
                $ssh->setInput($compose)->disableOutput()->setTimeout(20)->run();
            } catch (ProcessTimedOutException $exception) {
                throw new RemoteTransferException('SSH file transfer timed out.');
            }
            if (! $ssh->isSuccessful()) {
                throw new RemoteTransferException($ssh->getExitCode() === 255
                    ? 'SSH connection or authentication failed. Check the user and private key.'
                    : 'Could not write the file on the server. Check the SSH user home directory and permissions.');
            }
        } finally {
            @unlink($directory.'/key');
            @unlink($directory.'/known_hosts');
            @rmdir($directory);
        }
    }
}
