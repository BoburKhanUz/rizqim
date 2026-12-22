<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** routes/ofd_emulator.php (only with OFD_EMULATOR_ENABLED=true): never serves a production install. */
class OfdEmulatorController
{
    public function ofd(Request $request, string $path, OfdEmulatorEndpoints $endpoints): JsonResponse
    {
        $this->refuseProduction();
        $answer = $endpoints->ofd($request->method(), 'emp/' . $path, $request->getContent());
        abort_if($endpoints->emulator()->takeLostAnswer(), 500);

        return $this->respond($answer);
    }

    public function txkm(Request $request, string $path, OfdEmulatorEndpoints $endpoints): JsonResponse
    {
        $this->refuseProduction();

        return $this->respond($endpoints->txkm($request->method(), $path, $request->bearerToken()));
    }

    public function tasnif(Request $request, string $path, OfdEmulatorEndpoints $endpoints): JsonResponse
    {
        $this->refuseProduction();

        return $this->respond($endpoints->tasnif($request->method(), $path, $request->query->all()));
    }

    private function refuseProduction(): void
    {
        abort_if(config('app.env') === 'production', 404);
    }

    /** @param  array{0: int, 1: array<string, mixed>}  $answer */
    private function respond(array $answer): JsonResponse
    {
        return new JsonResponse($answer[1], $answer[0], [], JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    }
}
