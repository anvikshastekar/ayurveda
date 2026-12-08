# Ayurveda / Marma Educational Platform — Project Overview

## Purpose
The Ayurveda / Marma Educational Platform is a structured, secure web application designed for Ayurveda students, verified Sanskrit/Ayurveda teachers, and platform administrators to study Marma Vidya through interactive 2D SVG anatomy, verified Sanskrit shlokas, transliterations, meanings, and teacher-recorded pronunciation audio.

## Approved Architecture & Tech Stack
- **Frontend**: HTML5, CSS3, Vanilla JavaScript, Bootstrap 5.3.3, 2D SVG
- **Backend**: Core PHP 8.x, PHP Sessions, PHP PDO
- **Database**: MySQL (`utf8mb4_unicode_ci`)
- **Audio**: Pre-recorded `.mp3` audio files streamed safely via authenticated PHP range-capable endpoint (`backend/api/get-shloka.php`) and controlled with HTML5 Audio API

## User Roles
- **Student**: Browse body regions, search Marma points, explore interactive Front/Back/Hand SVG anatomy, read shlokas/transliterations/meanings, and play/pause/replay verified Sanskrit audio.
- **Teacher**: All Student capabilities plus creating/editing verified body regions, Marma records, SVG hotspots, shlokas, source citations, and uploading teacher-verified MP3 recordings.
- **Administrator**: Full Teacher capabilities plus deleting records and managing user accounts (`student`, `teacher`, `admin`).
