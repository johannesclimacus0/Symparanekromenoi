<?php

declare(strict_types=1);

namespace App\Modules\Servers\Jobs;

use App\Enums\WorkspaceRole;
use App\Models\Server;
use App\Models\ServerCredential;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

final class CheckServerConnection implements ShouldQueue
{
    use Queueable;

    public int $timeout = 45;

    public int $tries = 1;

    public function __construct(private int $serverId, private int $userId, private string $checkId) {}

    public function handle(): void
    {
        $server = Server::query()->find($this->serverId);
        $user = User::query()->find($this->userId);
        if (! $server || ! $user || ! $user->hasVerifiedEmail() || ! $server->workspace?->memberships()->where('user_id', $user->id)->whereIn('role', [WorkspaceRole::Owner->value, WorkspaceRole::Admin->value])->exists()) {
            $this->finish('failed', 'Access to the server is no longer available.');

            return;
        }

        $credential = ServerCredential::query()->where('server_id', $server->id)->first();
        if (! $credential || ! $server->ssh_user || ! $server->ssh_host_key_fingerprint) {
            $this->finish('failed', 'SSH user, host fingerprint and private key are required.');

            return;
        }

        $address = $server->address;
        if (! filter_var($address, FILTER_VALIDATE_IP)) {
            if (! filter_var($address, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                $this->finish('failed', 'Invalid server address.');

                return;
            }
            $records = dns_get_record($address, DNS_A);
            $address = $records[0]['ip'] ?? '';
        }
        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || preg_match('/^(127|0|169\\.254|224|225|226|227|228|229|23[0-9])\\./', $address)) {
            $this->finish('failed', 'Server address is not allowed.');

            return;
        }
        if (! preg_match('/^[a-z_][a-z0-9_-]{0,31}[$]?$/i', $server->ssh_user)) {
            $this->finish('failed', 'Invalid SSH user.');

            return;
        }

        $directory = sys_get_temp_dir().'/Symparanekromenoi-ssh-'.bin2hex(random_bytes(16));
        if (! mkdir($directory, 0700)) {
            $this->finish('failed', 'Could not prepare SSH connection.');

            return;
        }

        try {
            $scan = new Process(['ssh-keyscan', '-T', '5', '-p', (string) $server->ssh_port, $address]);
            $scan->setTimeout(8)->run();
            if (trim($scan->getOutput()) === '') {
                $this->finish('failed', 'Could not reach the SSH server. Check the address, port, and firewall.');

                return;
            }
            $knownHosts = '';
            foreach (explode("\n", $scan->getOutput()) as $line) {
                $parts = preg_split('/\\s+/', trim($line));
                if ($parts === false || count($parts) < 3 || str_starts_with($line, '#')) {
                    continue;
                }
                $key = base64_decode($parts[2], true);
                if ($key !== false && hash_equals($server->ssh_host_key_fingerprint, 'SHA256:'.rtrim(base64_encode(hash('sha256', $key, true)), '='))) {
                    $knownHosts .= $line."\n";
                }
            }
            if ($knownHosts === '') {
                $this->finish('failed', 'SSH host key does not match the saved fingerprint.');

                return;
            }

            file_put_contents($directory.'/known_hosts', $knownHosts);
            file_put_contents($directory.'/key', rtrim($credential->private_key, "\r\n")."\n");
            chmod($directory.'/key', 0600);
            $ssh = new Process(['ssh', '-F', '/dev/null', '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes', '-o', 'StrictHostKeyChecking=yes', '-o', 'UserKnownHostsFile='.$directory.'/known_hosts', '-o', 'GlobalKnownHostsFile=/dev/null', '-o', 'ConnectTimeout=5', '-i', $directory.'/key', '-p', (string) $server->ssh_port, '-l', $server->ssh_user, $address, 'true']);
            $ssh->setTimeout(12)->run();
            if (! $ssh->isSuccessful()) {
                $this->finish('failed', 'SSH authentication or connection failed.');

                return;
            }

            $docker = new Process([
                'ssh', '-F', '/dev/null', '-o', 'BatchMode=yes', '-o', 'IdentitiesOnly=yes',
                '-o', 'StrictHostKeyChecking=yes', '-o', 'UserKnownHostsFile='.$directory.'/known_hosts',
                '-o', 'GlobalKnownHostsFile=/dev/null', '-o', 'ConnectTimeout=5',
                '-i', $directory.'/key', '-p', (string) $server->ssh_port, '-l', $server->ssh_user,
                $address, "docker version --format '{{.Server.Version}}'",
            ]);
            try {
                $docker->setTimeout(12)->run();
                $version = trim($docker->getOutput());
                if (! $docker->isSuccessful() || ! preg_match('/^[0-9][0-9A-Za-z.+_-]{0,127}$/', $version)) {
                    $version = null;
                }
            } catch (Throwable $exception) {
                $version = null;
            }

            $this->finish('succeeded', 'SSH connection succeeded.', $version);
        } catch (Throwable $exception) {
            $this->finish('failed', 'SSH connection failed.');
        } finally {
            @unlink($directory.'/key');
            @unlink($directory.'/known_hosts');
            @rmdir($directory);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->finish('failed', 'Connection check worker failed.');
    }

    private function finish(string $status, string $message, ?string $dockerVersion = null): void
    {
        DB::table('servers')->where('id', $this->serverId)->where('connection_check_id', $this->checkId)->whereNull('deleted_at')->update([
            'connection_check_status' => $status,
            'docker_version' => $dockerVersion,
            'connection_check_message' => $message,
            'connection_checked_at' => now(),
        ]);
    }
}
