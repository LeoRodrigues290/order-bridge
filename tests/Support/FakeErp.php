<?php

namespace Tests\Support;

use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/**
 * The simulated ERP in its own process, with an empty database.
 */
final readonly class FakeErp
{
    private function __construct(public string $url, private string $database, private InvokedProcess $process) {}

    public static function start(): self
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $database = tempnam(sys_get_temp_dir(), 'erp');
        $process = Process::path(base_path())->env(['ERP_DATABASE' => $database])
            ->start([PHP_BINARY, '-S', $address, 'simulators/erp.php']);
        $erp = new self("http://{$address}", $database, $process);

        config(['erp.url' => $erp->url]);
        retry(100, fn () => $erp->references(), 50);

        return $erp;
    }

    /**
     * @return list<string> The order numbers that the ERP really has.
     */
    public function references(): array
    {
        return Http::get("{$this->url}/orders")->throw()->collect()->pluck('reference')->all();
    }

    public function failNext(string ...$failures): void
    {
        foreach ($failures as $failure) {
            Http::post("{$this->url}/_simulate", ['failure' => $failure, 'times' => 1])->throw();
        }
    }

    public function stop(): void
    {
        $this->process->stop();
        @unlink($this->database);
    }
}
