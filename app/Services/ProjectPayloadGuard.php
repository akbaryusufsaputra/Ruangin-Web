<?php

namespace App\Services;

/**
 * Keeps room data that older app versions do not know about.
 *
 * payload_json is the app's ProjectSnapshot: { v, project, floors, rooms: [...], ... }.
 * Since Dec 2026 a room carries:
 *  - `notesJson` (canvas notes, DB schema v7), and
 *  - `info` (Kartu Ruangan) and `areaId` per area inside `floorMaterialConfigJson`
 *    (a JSON string: area key => config).
 * An app from before that drops these fields when it re-sends an edited project.
 * For pushes without X-App-Build, this copies them back from the stored payload,
 * per room id and per area key, instead of letting the push wipe them.
 *
 * Limits: a room or area the old app removed stays removed, and an area whose key
 * changed (walls moved on the old app) cannot be matched, so its `info` is lost.
 */
class ProjectPayloadGuard
{
    private const AREA_FIELDS = ['info', 'areaId'];

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    /** The incoming payload with dropped room data restored; the incoming string itself when nothing was restored. */
    public static function keepNewRoomData(?string $stored, ?string $incoming): ?string
    {
        if (blank($stored) || blank($incoming)) {
            return $incoming;
        }

        // Objects, not arrays, so `{}` survives a re-encode as `{}` and not `[]`.
        $old = json_decode($stored);
        $new = json_decode($incoming);
        if (! is_object($old) || ! is_object($new) || ! is_array($old->rooms ?? null) || ! is_array($new->rooms ?? null)) {
            return $incoming;
        }

        $storedRooms = [];
        foreach ($old->rooms as $room) {
            if (is_object($room) && is_string($room->id ?? null)) {
                $storedRooms[$room->id] = $room;
            }
        }

        $changed = false;
        foreach ($new->rooms as $room) {
            if (! is_object($room) || ! is_string($room->id ?? null) || ! isset($storedRooms[$room->id])) {
                continue;
            }
            $prev = $storedRooms[$room->id];

            if (($room->notesJson ?? null) === null && ($prev->notesJson ?? null) !== null) {
                $room->notesJson = $prev->notesJson;
                $changed = true;
            }

            $areas = self::mergeAreaConfigs($prev->floorMaterialConfigJson ?? null, $room->floorMaterialConfigJson ?? null);
            if ($areas !== null) {
                $room->floorMaterialConfigJson = $areas;
                $changed = true;
            }
        }

        return $changed ? json_encode($new, self::JSON_FLAGS) : $incoming;
    }

    /** Re-encoded area configs with `info`/`areaId` copied back per area key, or null when nothing changed. */
    private static function mergeAreaConfigs(mixed $storedRaw, mixed $incomingRaw): ?string
    {
        if (! is_string($storedRaw) || ! is_string($incomingRaw) || $storedRaw === '' || $incomingRaw === '') {
            return null;
        }

        $stored = json_decode($storedRaw);
        $incoming = json_decode($incomingRaw);
        if (! is_object($stored) || ! is_object($incoming)) {
            return null;
        }

        $storedAreas = get_object_vars($stored);
        $changed = false;
        foreach (get_object_vars($incoming) as $key => $area) {
            $prev = $storedAreas[$key] ?? null;
            if (! is_object($area) || ! is_object($prev)) {
                continue;
            }
            foreach (self::AREA_FIELDS as $field) {
                if (! property_exists($area, $field) && property_exists($prev, $field)) {
                    $area->{$field} = $prev->{$field};
                    $changed = true;
                }
            }
        }

        return $changed ? json_encode($incoming, self::JSON_FLAGS) : null;
    }
}
