/**
 * Reusable HTML5 Audio player and Sanskrit Shloka renderer.
 * Uses textContent exclusively for all database-derived content.
 */
(function (window, document) {
  'use strict';

  function formatTime(seconds) {
    if (!Number.isFinite(seconds) || seconds < 0) return '0:00';
    const mins = Math.floor(seconds / 60);
    const secs = Math.floor(seconds % 60);
    return `${mins}:${secs < 10 ? '0' : ''}${secs}`;
  }

  function createShlokaCard(shloka) {
    const { AppPaths, createEl } = window.MarmaApp;

    const card = createEl('article', 'shloka-card p-3 mb-3');

    if (shloka.title || shloka.verse_reference) {
      const topRow = createEl('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-2');
      topRow.appendChild(createEl('h3', 'h6 mb-0 text-uppercase text-muted', shloka.title || 'Sanskrit Shloka'));
      if (shloka.verse_reference) {
        topRow.appendChild(createEl('span', 'badge badge-accent', shloka.verse_reference));
      }
      card.appendChild(topRow);
    }

    card.appendChild(createEl('p', 'sanskrit-text mb-2', shloka.sanskrit_text));

    const translitWrap = createEl('div', 'mb-2');
    translitWrap.appendChild(createEl('strong', 'small text-muted d-block', 'Transliteration'));
    translitWrap.appendChild(createEl('p', 'fst-italic mb-0', shloka.transliteration));
    card.appendChild(translitWrap);

    const meaningWrap = createEl('div', 'mb-3');
    meaningWrap.appendChild(createEl('strong', 'small text-muted d-block', 'Meaning'));
    meaningWrap.appendChild(createEl('p', 'mb-0', shloka.meaning));
    card.appendChild(meaningWrap);

    if (shloka.verified_teacher_name) {
      card.appendChild(createEl('div', 'small text-muted mb-2', `Pronunciation verified by: ${shloka.verified_teacher_name}`));
    }

    if (shloka.has_audio && shloka.audio_stream_url) {
      const audioUrl = AppPaths.backendUrl(shloka.audio_stream_url);
      const audio = new Audio(audioUrl);
      audio.preload = 'metadata';

      const controls = createEl('div', 'audio-controls-bar d-flex align-items-center gap-2');
      const playBtn = createEl('button', 'btn btn-sm btn-marma', 'Play');
      playBtn.type = 'button';
      playBtn.setAttribute('aria-label', 'Play Sanskrit shloka pronunciation');

      const pauseBtn = createEl('button', 'btn btn-sm btn-outline-marma', 'Pause');
      pauseBtn.type = 'button';
      pauseBtn.disabled = true;
      pauseBtn.setAttribute('aria-label', 'Pause audio');

      const replayBtn = createEl('button', 'btn btn-sm btn-outline-secondary', 'Replay');
      replayBtn.type = 'button';
      replayBtn.setAttribute('aria-label', 'Replay audio from beginning');

      const seeker = createEl('input', 'form-range audio-progress flex-grow-1 mx-2');
      seeker.type = 'range';
      seeker.min = '0';
      seeker.max = '100';
      seeker.value = '0';
      seeker.setAttribute('aria-label', 'Audio playback progress');

      const timeLabel = createEl('span', 'small font-monospace text-muted', '0:00 / 0:00');
      const statusMsg = createEl('div', 'small text-danger mt-1 d-none');

      playBtn.addEventListener('click', () => {
        statusMsg.classList.add('d-none');
        audio.play().catch(() => {
          statusMsg.textContent = 'Unable to play this audio recording.';
          statusMsg.classList.remove('d-none');
        });
      });

      pauseBtn.addEventListener('click', () => {
        audio.pause();
      });

      replayBtn.addEventListener('click', () => {
        statusMsg.classList.add('d-none');
        audio.currentTime = 0;
        audio.play().catch(() => {
          statusMsg.textContent = 'Unable to replay this audio recording.';
          statusMsg.classList.remove('d-none');
        });
      });

      seeker.addEventListener('input', () => {
        if (Number.isFinite(audio.duration) && audio.duration > 0) {
          audio.currentTime = (Number(seeker.value) / 100) * audio.duration;
        }
      });

      audio.addEventListener('loadedmetadata', () => {
        timeLabel.textContent = `0:00 / ${formatTime(audio.duration)}`;
      });

      audio.addEventListener('timeupdate', () => {
        if (Number.isFinite(audio.duration) && audio.duration > 0) {
          seeker.value = String(Math.round((audio.currentTime / audio.duration) * 100));
          timeLabel.textContent = `${formatTime(audio.currentTime)} / ${formatTime(audio.duration)}`;
        }
      });

      audio.addEventListener('play', () => {
        playBtn.disabled = true;
        pauseBtn.disabled = false;
      });

      audio.addEventListener('pause', () => {
        playBtn.disabled = false;
        pauseBtn.disabled = true;
      });

      audio.addEventListener('ended', () => {
        playBtn.disabled = false;
        pauseBtn.disabled = true;
        seeker.value = '0';
      });

      audio.addEventListener('error', () => {
        statusMsg.textContent = 'Audio file could not be loaded.';
        statusMsg.classList.remove('d-none');
      });

      controls.appendChild(playBtn);
      controls.appendChild(pauseBtn);
      controls.appendChild(replayBtn);
      controls.appendChild(seeker);
      controls.appendChild(timeLabel);
      card.appendChild(controls);
      card.appendChild(statusMsg);
    } else {
      card.appendChild(createEl('div', 'small text-muted fst-italic', 'Audio recording not yet uploaded for this shloka.'));
    }

    return card;
  }

  window.MarmaAudio = {
    createShlokaCard,
  };
})(window, document);
