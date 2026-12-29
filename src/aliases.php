<?php

declare(strict_types=1);

if (! class_exists(\Ciplnew\BugTrackingPhp\BugTrack::class, false)) {
    class_alias(\Ciplnew\BugTracking\BugTrack::class, \Ciplnew\BugTrackingPhp\BugTrack::class);
}
