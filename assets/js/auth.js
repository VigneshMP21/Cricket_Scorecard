/*
 * CPT League - Authentication Interactions & Accessibility
 * Handles post-interaction validation, accessible ARIA announcements,
 * password visibility toggles, password strength/match, and photo uploader + Cropper.js.
 */

(function () {
  'use strict';

  /* ========================================================================
     1. Polite Live Region Announcer (Single page-level announcer)
     ======================================================================== */
  const announcer = document.createElement('div');
  announcer.setAttribute('aria-live', 'polite');
  announcer.className = 'cpt-sr-only';
  document.addEventListener('DOMContentLoaded', () => {
    document.body.appendChild(announcer);
  });

  let announceTimer = null;
  let announcedField = null;

  function announceMessage(text) {
    clearTimeout(announceTimer);
    announcer.textContent = '';
    announceTimer = setTimeout(() => {
      announcer.textContent = text;
    }, 350);
  }

  /* ========================================================================
     2. Password Visibility Toggles
     ======================================================================== */
  function initPasswordToggles() {
    document.querySelectorAll('.cpt-pw-toggle').forEach((btn) => {
      btn.addEventListener('click', () => {
        const targetId = btn.getAttribute('data-target');
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) return;

        const isShown = input.type === 'text';
        input.type = isShown ? 'password' : 'text';
        btn.setAttribute('aria-pressed', isShown ? 'false' : 'true');
        btn.setAttribute('aria-label', isShown ? 'Show password' : 'Hide password');
      });
    });
  }

  /* ========================================================================
     3. Post-Interaction Validation (blur to show, input to clear, submit gate)
     ======================================================================== */
  function getErrorElement(input) {
    const id = input.dataset.error;
    return id ? document.getElementById(id) : null;
  }

  function linkErrorDescribedBy(input, shown) {
    const errorId = input.dataset.error;
    if (!errorId) return;
    const ids = (input.getAttribute('aria-describedby') || '')
      .split(/\s+/)
      .filter((id) => id && id !== errorId);
    if (shown) ids.push(errorId);
    if (ids.length) {
      input.setAttribute('aria-describedby', ids.join(' '));
    } else {
      input.removeAttribute('aria-describedby');
    }
  }

  function normalizePhoneDigits(raw) {
    let digits = (raw || '').replace(/\D+/g, '');
    if (digits.length === 12 && digits.startsWith('91')) {
      digits = digits.slice(2);
    } else if (digits.length === 11 && digits.startsWith('0')) {
      digits = digits.slice(1);
    }
    return digits;
  }

  function getCustomValidationMessage(input) {
    // Clear any previous custom error before re-evaluating native constraints
    input.setCustomValidity('');
    const val = input.value;
    const trimmed = val.trim();

    if (input.hasAttribute('required') && trimmed === '') {
      return input.dataset.requiredMsg || 'This field is required.';
    }
    if (input.id === 'login_identifier' && trimmed !== '') {
      const form = document.getElementById('loginForm');
      const mode = form?.dataset.mode === 'phone' ? 'phone' : 'email';
      const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(trimmed);
      const digits = normalizePhoneDigits(trimmed);
      const phoneOk = !trimmed.includes('@') && /^[0-9]{10}$/.test(digits);
      if (emailOk || phoneOk) {
        return '';
      }
      return mode === 'phone'
        ? 'Please enter a valid 10-digit mobile number.'
        : (input.dataset.invalidMsg || 'Please enter a valid email address or 10-digit mobile number.');
    }
    if (input.type === 'email' && trimmed !== '') {
      const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(trimmed);
      if (!emailOk) {
        return input.dataset.invalidMsg || 'Please enter a valid email address.';
      }
    }
    if (input.id === 'phone' && trimmed !== '') {
      if (!/^[0-9]{10}$/.test(trimmed)) {
        return 'Phone number must be exactly 10 digits.';
      }
    }
    if (input.id === 'otp' && trimmed !== '') {
      if (!/^[0-9]{6}$/.test(trimmed)) {
        return 'Please enter the 6-digit verification code.';
      }
    }
    if ((input.id === 'password' || input.id === 'new_password') && input.minLength > 0 && val.length < input.minLength) {
      return `Password must be at least ${input.minLength} characters.`;
    }
    if (input.id === 'confirm_password') {
      const primaryPw = document.getElementById('password') || document.getElementById('new_password');
      if (primaryPw && val !== primaryPw.value) {
        return 'Passwords do not match.';
      }
    }
    if (!input.validity.valid) {
      return input.validationMessage || 'Please check this field.';
    }
    return '';
  }

  function validateField(input, showFeedback = true, announce = false) {
    if (!input || input.type === 'hidden' || input.type === 'file' || input.type === 'checkbox') {
      return true;
    }

    const msg = getCustomValidationMessage(input);
    input.setCustomValidity(msg);
    const isValid = msg === '';
    const errEl = getErrorElement(input);

    if (showFeedback) {
      input.classList.toggle('cpt-is-invalid', !isValid);
      input.classList.toggle('cpt-is-valid', isValid && input.value.trim() !== '');
      input.setAttribute('aria-invalid', isValid ? 'false' : 'true');
      linkErrorDescribedBy(input, !isValid);

      if (errEl) {
        const textSpan = errEl.querySelector('.cpt-err-text');
        if (textSpan) {
          textSpan.textContent = msg;
        }
        errEl.classList.toggle('is-visible', !isValid);
      }

      if (!isValid && announce) {
        const label = input.labels?.[0]?.textContent?.replace('*', '').trim() || '';
        announcedField = input;
        announceMessage(label ? `${label}: ${msg}` : msg);
      } else if (isValid && announcedField === input) {
        clearTimeout(announceTimer);
        announcer.textContent = '';
      }
    }

    return isValid;
  }

  function initFormValidation() {
    document.querySelectorAll('form[data-cpt-validate]').forEach((form) => {
      const dirtyMap = new WeakMap();
      const inputs = form.querySelectorAll('input.cpt-input');

      inputs.forEach((input) => {
        input.setAttribute('aria-invalid', 'false');

        input.addEventListener('input', () => {
          const state = dirtyMap.get(input) || { touched: false, blurred: false };
          state.touched = true;
          dirtyMap.set(input, state);

          // Sanitize numeric-only fields safely
          if (input.id === 'phone' || input.id === 'otp') {
            const cleaned = input.value.replace(/[^0-9]/g, '');
            if (cleaned !== input.value) input.value = cleaned;
          }

          // Clear errors immediately as soon as fixed; only display live if previously blurred
          if (state.blurred || input.classList.contains('cpt-is-invalid')) {
            validateField(input, true, false);
          } else {
            input.setCustomValidity('');
          }

          // Re-check confirm_password if primary password changed after interaction
          if ((input.id === 'password' || input.id === 'new_password')) {
            const confirmInput = document.getElementById('confirm_password');
            if (confirmInput && confirmInput.value !== '') {
              updatePasswordMatchUI();
              if (confirmInput.classList.contains('cpt-is-invalid') || dirtyMap.get(confirmInput)?.blurred) {
                validateField(confirmInput, true, false);
              }
            }
          }
        });

        input.addEventListener('blur', () => {
          const state = dirtyMap.get(input) || { touched: false, blurred: false };
          state.blurred = true;
          dirtyMap.set(input, state);

          if (state.touched || input.value.trim() !== '') {
            validateField(input, true, true);
          }
        });
      });

      form.addEventListener('submit', (e) => {
        if (form.dataset.ready === 'true') return;

        let firstInvalid = null;

        inputs.forEach((input) => {
          const state = dirtyMap.get(input) || { touched: true, blurred: true };
          state.touched = true;
          state.blurred = true;
          dirtyMap.set(input, state);

          const ok = validateField(input, true, false);
          if (!ok && !firstInvalid) {
            firstInvalid = input;
          }
        });

        // Validate required profile photo if present on registration
        const photoInput = form.querySelector('#profile_image[required]');
        if (photoInput && (!photoInput.files || photoInput.files.length === 0)) {
          const uploadZone = document.getElementById('uploadZone');
          const photoErr = document.getElementById('photo-error');
          if (uploadZone) uploadZone.classList.add('is-invalid');
          if (photoErr) {
            const textSpan = photoErr.querySelector('.cpt-err-text');
            if (textSpan) textSpan.textContent = 'Please select and crop a player profile photo (JPG or PNG, max 2MB).';
            photoErr.classList.add('is-visible');
          }
          if (!firstInvalid) {
            firstInvalid = document.getElementById('browsePhotoBtn') || photoInput;
          }
        }

        if (firstInvalid) {
          e.preventDefault();
          firstInvalid.focus({ preventScroll: false });
          const errMsg = getCustomValidationMessage(firstInvalid) || 'Please review the highlighted fields.';
          announceMessage(errMsg);
          return;
        }

        // Valid payload -> lock primary submit button and show loading state
        const submitBtn = form.querySelector('button[type="submit"][data-loading-label]') || form.querySelector('button[type="submit"]');
        if (submitBtn) {
          // If submit button has a name/value (e.g., send_otp / verify_reset), preserve it before disabling
          if (submitBtn.name && !form.querySelector(`input[type="hidden"][name="${submitBtn.name}"]`)) {
            const hiddenAction = document.createElement('input');
            hiddenAction.type = 'hidden';
            hiddenAction.name = submitBtn.name;
            hiddenAction.value = submitBtn.value || '1';
            form.appendChild(hiddenAction);
          }

          submitBtn.disabled = true;
          submitBtn.classList.add('is-loading');
          const textNode = submitBtn.querySelector('.cpt-btn-text');
          if (textNode && submitBtn.dataset.loadingLabel) {
            textNode.textContent = submitBtn.dataset.loadingLabel;
          }
        }

        // Preserve OneSignal Android WebView retry capture when present
        const playerIdField = document.getElementById('onesignal_player_id');
        if (playerIdField && typeof Android !== 'undefined' && typeof Android.getPlayerId === 'function') {
          e.preventDefault();
          let attempts = 0;
          const maxAttempts = 10;

          function attemptCapture() {
            const pid = Android.getPlayerId();
            if (pid && pid.length > 0) {
              playerIdField.value = pid;
              form.dataset.ready = 'true';
              form.submit();
            } else {
              attempts += 1;
              if (attempts < maxAttempts) {
                setTimeout(attemptCapture, 300);
              } else {
                form.dataset.ready = 'true';
                form.submit();
              }
            }
          }

          attemptCapture();
        }
      });
    });
  }

  /* ========================================================================
     4. Password Strength Indicator & Real-Time Match Feedback
     ======================================================================== */
  function evaluatePasswordStrength(pw) {
    if (!pw) return { level: 0, label: 'Enter password' };
    let score = 0;
    if (pw.length >= 6) score += 1;
    if (pw.length >= 8) score += 1;
    if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score += 1;
    if (/[0-9]/.test(pw) || /[^A-Za-z0-9]/.test(pw)) score += 1;

    if (pw.length < 6) {
      return { level: 1, label: 'Too short' };
    }
    if (score <= 1) return { level: 1, label: 'Weak' };
    if (score === 2) return { level: 2, label: 'Fair' };
    if (score === 3) return { level: 3, label: 'Good' };
    return { level: 4, label: 'Strong' };
  }

  function updatePasswordMatchUI() {
    const primaryPw = document.getElementById('password') || document.getElementById('new_password');
    const confirmPw = document.getElementById('confirm_password');
    const matchBox = document.getElementById('pwMatchFeedback');
    if (!primaryPw || !confirmPw || !matchBox) return;

    const p1 = primaryPw.value;
    const p2 = confirmPw.value;

    if (p2 === '') {
      matchBox.className = 'cpt-pw-match';
      matchBox.innerHTML = '';
      return;
    }

    if (p1 === p2) {
      matchBox.className = 'cpt-pw-match is-match';
      matchBox.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg><span>Passwords match</span>';
    } else {
      matchBox.className = 'cpt-pw-match is-mismatch';
      matchBox.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg><span>Passwords do not match</span>';
    }
  }

  function initPasswordFeedback() {
    const primaryPw = document.getElementById('password') || document.getElementById('new_password');
    const confirmPw = document.getElementById('confirm_password');
    const strengthEl = document.getElementById('pwStrengthBox');
    const strengthLabel = document.getElementById('pwStrengthLabel');
    const minRule = document.getElementById('pwMinRule');

    if (primaryPw && strengthEl) {
      primaryPw.addEventListener('input', () => {
        const val = primaryPw.value;
        const { level, label } = evaluatePasswordStrength(val);
        strengthEl.setAttribute('data-level', String(level));
        if (strengthLabel) strengthLabel.textContent = label;
        if (minRule) minRule.classList.toggle('is-met', val.length >= 6);
        updatePasswordMatchUI();
      });
    }

    if (confirmPw) {
      confirmPw.addEventListener('input', updatePasswordMatchUI);
    }
  }

  /* ========================================================================
     5. Compact Player Profile Photo Uploader + Cropper.js
     ======================================================================== */
  function initPhotoUploader() {
    const imageInput = document.getElementById('profile_image');
    const uploadZone = document.getElementById('uploadZone');
    const browseBtn = document.getElementById('browsePhotoBtn');
    const removeBtn = document.getElementById('removePhotoBtn');
    const previewImg = document.getElementById('imagePreview');
    const uploadTitle = document.getElementById('uploadZoneTitle');
    const uploadSub = document.getElementById('uploadZoneSub');
    const progressWrap = document.getElementById('uploadProgressWrap');
    const progressFill = document.getElementById('uploadProgressFill');
    const photoError = document.getElementById('photo-error');
    const cropModalEl = document.getElementById('cropModal');
    const imageToCrop = document.getElementById('imageToCrop');
    const cropBtn = document.getElementById('cropBtn');

    if (!imageInput || !uploadZone || !cropModalEl || typeof bootstrap === 'undefined') return;

    let cropper = null;
    const cropModal = new bootstrap.Modal(cropModalEl);
    let activeObjectUrl = null;
    let savedCroppedFile = null;

    function showPhotoError(msg) {
      uploadZone.classList.add('is-invalid');
      if (photoError) {
        const span = photoError.querySelector('.cpt-err-text');
        if (span) span.textContent = msg;
        photoError.classList.add('is-visible');
      }
      announceMessage(msg);
    }

    function clearPhotoError() {
      uploadZone.classList.remove('is-invalid');
      if (photoError) photoError.classList.remove('is-visible');
    }

    function setProgress(pct, visible) {
      if (!progressWrap || !progressFill) return;
      progressWrap.classList.toggle('is-visible', visible);
      progressFill.style.width = pct + '%';
    }

    function restoreSavedFileIfCancelled() {
      if (savedCroppedFile) {
        const dt = new DataTransfer();
        dt.items.add(savedCroppedFile);
        imageInput.files = dt.files;
      } else {
        imageInput.value = '';
      }
    }

    function handleSelectedFile(file) {
      clearPhotoError();
      if (!file) return;

      const ext = file.name.split('.').pop()?.toLowerCase() || '';
      const validExts = ['jpg', 'jpeg', 'png'];
      const validMimes = ['image/jpeg', 'image/jpg', 'image/png'];

      if (!validExts.includes(ext) && !validMimes.includes(file.type)) {
        restoreSavedFileIfCancelled();
        showPhotoError('Unsupported format. Please choose a JPG, JPEG, or PNG image.');
        return;
      }

      if (file.size > 5 * 1024 * 1024) {
        restoreSavedFileIfCancelled();
        showPhotoError('Image must be 5MB or smaller.');
        return;
      }

      setProgress(35, true);
      const reader = new FileReader();
      reader.onprogress = (ev) => {
        if (ev.lengthComputable) {
          const pct = Math.min(85, Math.round((ev.loaded / ev.total) * 85));
          setProgress(pct, true);
        }
      };
      reader.onload = (ev) => {
        setProgress(100, false);
        imageToCrop.src = ev.target.result;
        if (cropper) {
          cropper.destroy();
          cropper = null;
        }
        cropModal.show();
      };
      reader.onerror = () => {
        setProgress(0, false);
        restoreSavedFileIfCancelled();
        showPhotoError('Could not read the selected image. Please try another file.');
      };
      reader.readAsDataURL(file);
    }

    browseBtn?.addEventListener('click', () => {
      imageInput.click();
    });

    uploadZone.addEventListener('click', (e) => {
      if (e.target.closest('button')) return;
      imageInput.click();
    });

    imageInput.addEventListener('change', (e) => {
      const files = e.target.files;
      if (!files || files.length === 0) return;
      const file = files[0];
      if (file.cropped) return;

      // Clear temporary selection until user confirms crop
      imageInput.value = '';
      handleSelectedFile(file);
    });

    // Drag & drop events
    ['dragenter', 'dragover'].forEach((evName) => {
      uploadZone.addEventListener(evName, (e) => {
        e.preventDefault();
        e.stopPropagation();
        uploadZone.classList.add('is-dragover');
      });
    });

    ['dragleave', 'drop'].forEach((evName) => {
      uploadZone.addEventListener(evName, (e) => {
        e.preventDefault();
        e.stopPropagation();
        uploadZone.classList.remove('is-dragover');
      });
    });

    uploadZone.addEventListener('drop', (e) => {
      const dtFiles = e.dataTransfer?.files;
      if (dtFiles && dtFiles.length > 0) {
        handleSelectedFile(dtFiles[0]);
      }
    });

    // Cropper modal lifecycle
    cropModalEl.addEventListener('shown.bs.modal', () => {
      if (typeof Cropper === 'undefined') return;
      cropper = new Cropper(imageToCrop, {
        aspectRatio: 1,
        viewMode: 1,
        autoCropArea: 0.92,
      });
    });

    cropModalEl.addEventListener('hidden.bs.modal', () => {
      if (cropper) {
        cropper.destroy();
        cropper = null;
      }
      if (!savedCroppedFile) {
        imageInput.value = '';
      } else {
        restoreSavedFileIfCancelled();
      }
    });

    function canvasToBlobAsync(canvas, mime, quality) {
      return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), mime, quality);
      });
    }

    async function compressCanvasUnderTwoMb(sourceCanvas) {
      const targetMaxBytes = 2 * 1024 * 1024 - 1;
      const qualitySteps = [0.92, 0.88, 0.84, 0.8, 0.75];

      for (const quality of qualitySteps) {
        const blob = await canvasToBlobAsync(sourceCanvas, 'image/jpeg', quality);
        if (blob && blob.size <= targetMaxBytes) {
          return { blob, width: sourceCanvas.width };
        }
      }

      // Safety fallback at 512x512 if high-res canvas stayed above 2MB
      const fallbackCanvas = document.createElement('canvas');
      fallbackCanvas.width = 512;
      fallbackCanvas.height = 512;
      const fCtx = fallbackCanvas.getContext('2d');
      if (fCtx) {
        fCtx.fillStyle = '#ffffff';
        fCtx.fillRect(0, 0, 512, 512);
        fCtx.imageSmoothingEnabled = true;
        fCtx.imageSmoothingQuality = 'high';
        fCtx.drawImage(sourceCanvas, 0, 0, 512, 512);
        for (const quality of [0.88, 0.82, 0.76]) {
          const blob = await canvasToBlobAsync(fallbackCanvas, 'image/jpeg', quality);
          if (blob && blob.size <= targetMaxBytes) {
            return { blob, width: 512 };
          }
        }
      }

      const lastBlob = await canvasToBlobAsync(sourceCanvas, 'image/jpeg', 0.75);
      return { blob: lastBlob, width: sourceCanvas.width };
    }

    function applyCroppedBlob(blob, filename, mime, pixelSize = 512) {
      const croppedFile = new File([blob], filename, { type: mime });
      croppedFile.cropped = true;
      savedCroppedFile = croppedFile;

      const dt = new DataTransfer();
      dt.items.add(croppedFile);
      imageInput.files = dt.files;

      if (activeObjectUrl) URL.revokeObjectURL(activeObjectUrl);
      activeObjectUrl = URL.createObjectURL(blob);

      previewImg.src = activeObjectUrl;
      previewImg.classList.add('is-visible');
      uploadZone.classList.add('has-file');
      clearPhotoError();

      const sizeLabel = blob.size >= 1024 * 1024
        ? `${(blob.size / (1024 * 1024)).toFixed(2)} MB`
        : `${Math.max(1, Math.round(blob.size / 1024))} KB`;
      if (uploadTitle) uploadTitle.textContent = 'Player photo ready';
      if (uploadSub) uploadSub.textContent = `${pixelSize} × ${pixelSize} optimized • ${sizeLabel}`;
      if (browseBtn) browseBtn.textContent = 'Change Photo';

      cropModal.hide();
    }

    cropBtn?.addEventListener('click', async () => {
      if (!cropper) return;
      const origHtml = cropBtn.innerHTML;
      cropBtn.disabled = true;
      cropBtn.textContent = 'Optimizing...';

      try {
        const cropData = cropper.getData(true);
        const outputDim = Math.max(512, Math.min(800, Math.round(cropData.width || 800)));
        const canvas = cropper.getCroppedCanvas({
          width: outputDim,
          height: outputDim,
          fillColor: '#ffffff',
          imageSmoothingEnabled: true,
          imageSmoothingQuality: 'high',
        });
        if (!canvas) return;

        const { blob, width } = await compressCanvasUnderTwoMb(canvas);
        if (blob) {
          applyCroppedBlob(blob, 'profile_cropped.jpg', 'image/jpeg', width);
        }
      } finally {
        cropBtn.disabled = false;
        cropBtn.innerHTML = origHtml;
      }
    });

    removeBtn?.addEventListener('click', () => {
      savedCroppedFile = null;
      imageInput.value = '';
      if (activeObjectUrl) {
        URL.revokeObjectURL(activeObjectUrl);
        activeObjectUrl = null;
      }
      previewImg.removeAttribute('src');
      previewImg.classList.remove('is-visible');
      uploadZone.classList.remove('has-file');
      if (uploadTitle) uploadTitle.textContent = 'Upload Player Photo';
      if (uploadSub) uploadSub.textContent = 'Drag & drop here or browse • JPG, PNG up to 5MB (saved <2MB)';
      if (browseBtn) browseBtn.textContent = 'Browse Files';
      browseBtn?.focus();
    });
  }

  /* ========================================================================
     6. Full-Page Top-Layer Dialogs (Guidelines & Success) & Toast Helper
     ======================================================================== */
  function enableLightDismissFallback(dialog) {
    if (!dialog || 'closedBy' in HTMLDialogElement.prototype) return;
    const isOutside = (e) => {
      const r = dialog.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    let pressedOutside = false;
    dialog.addEventListener('pointerdown', (e) => {
      pressedOutside = isOutside(e);
    });
    dialog.addEventListener('pointerup', (e) => {
      if (pressedOutside && isOutside(e)) {
        dialog.close();
      }
    });
  }

  function initAnnouncementModal() {
    const successDialog = document.getElementById('successModal');
    if (successDialog && successDialog.dataset.autoOpen === 'true' && typeof successDialog.showModal === 'function') {
      if (!successDialog.open) successDialog.showModal();
    }

    const dialog = document.getElementById('announcementOverlay');
    if (!dialog) return;

    const btnClose = document.getElementById('btnCloseOverlay');
    const btnUnderstand = document.getElementById('btnUnderstand');
    const btnUnderstandLabel = document.getElementById('btnUnderstandLabel');
    const openTrigger = document.getElementById('openGuidelinesBtn');
    const modalTitle = document.getElementById('announcementModalTitle');
    const modalSub = document.getElementById('announcementModalSub');
    const langBtns = dialog.querySelectorAll('.cpt-lang-btn');
    const contentEn = document.getElementById('content-english');
    const contentTa = document.getElementById('content-tamil');

    function setLanguage(lang) {
      const isTamil = lang === 'tamil';
      if (contentEn) contentEn.hidden = isTamil;
      if (contentTa) contentTa.hidden = !isTamil;

      if (modalTitle) {
        modalTitle.textContent = isTamil ? 'வீரர் பதிவு வழிகாட்டுதல்கள்' : 'Player Registration Guidelines';
      }
      if (modalSub) {
        modalSub.textContent = isTamil
          ? 'உங்கள் வீரர் கணக்கைத் தொடங்கும் முன் கீழ்கண்ட விதிமுறைகளைப் படிக்கவும்.'
          : 'Please review these league requirements before creating your player account.';
      }
      if (btnUnderstandLabel) {
        btnUnderstandLabel.textContent = isTamil ? 'புரிந்து கொண்டேன், தொடரவும்' : 'I Understand & Continue';
      }

      langBtns.forEach((b) => {
        const active = b.getAttribute('data-lang') === lang;
        b.classList.toggle('is-active', active);
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
    }

    function openDialog() {
      if (typeof dialog.showModal === 'function') {
        if (!dialog.open) dialog.showModal();
      } else {
        dialog.setAttribute('open', '');
      }
    }

    function closeDialog() {
      if (typeof dialog.close === 'function') {
        if (dialog.open) dialog.close();
      } else {
        dialog.removeAttribute('open');
      }
    }

    enableLightDismissFallback(dialog);
    setLanguage('english');

    if (dialog.dataset.autoShow === 'true') {
      openDialog();
    }

    openTrigger?.addEventListener('click', openDialog);
    btnClose?.addEventListener('click', closeDialog);
    btnUnderstand?.addEventListener('click', closeDialog);

    langBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        setLanguage(btn.getAttribute('data-lang') || 'english');
      });
    });
  }

  window.cptShowToast = function (message, type = 'info') {
    let stack = document.getElementById('cptToastStack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'cptToastStack';
      stack.className = 'cpt-toast-stack';
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }

    const toast = document.createElement('div');
    toast.className = `cpt-toast cpt-toast--${type}`;
    toast.setAttribute('role', 'status');
    toast.textContent = message;
    stack.appendChild(toast);

    setTimeout(() => {
      toast.remove();
    }, 4500);
  };

  /* ========================================================================
     7. Forgot Password OTP Resend Handler
     ======================================================================== */
  function initResendOtp() {
    const resendBtn = document.getElementById('resendOtpBtn');
    if (!resendBtn) return;

    let timer = null;

    resendBtn.addEventListener('click', () => {
      const emailInput = document.querySelector('#resetForm input[name="email"]');
      const email = emailInput ? emailInput.value : '';
      if (!email) return;

      resendBtn.disabled = true;
      resendBtn.textContent = 'Sending...';

      const formData = new FormData();
      formData.append('email', email);
      formData.append('resend_otp', '1');

      fetch('forgot_password.php', {
        method: 'POST',
        body: formData,
      })
        .then((res) => res.text())
        .then((html) => {
          const doc = new DOMParser().parseFromString(html, 'text/html');
          const alert = doc.querySelector('.cpt-alert, .alert');
          if (alert) {
            const isSuccess = alert.classList.contains('cpt-alert--success') || alert.classList.contains('alert-success');
            window.cptShowToast(alert.textContent.trim(), isSuccess ? 'success' : 'error');
          } else {
            window.cptShowToast('Verification code sent. Please check your inbox.', 'success');
          }
        })
        .catch(() => {
          window.cptShowToast('Failed to resend OTP. Please try again.', 'error');
        })
        .finally(() => {
          clearInterval(timer);
          let seconds = 30;
          resendBtn.textContent = `Resend (${seconds}s)`;
          timer = setInterval(() => {
            seconds -= 1;
            if (seconds <= 0) {
              clearInterval(timer);
              resendBtn.disabled = false;
              resendBtn.textContent = 'Resend Code';
            } else {
              resendBtn.textContent = `Resend (${seconds}s)`;
            }
          }, 1000);
        });
    });
  }

  function initLoginModeToggle() {
    const form = document.getElementById('loginForm');
    const modeInput = document.getElementById('loginModeInput');
    const identifierInput = document.getElementById('login_identifier');
    const labelText = document.querySelector('#loginIdentifierLabel .cpt-label-text');
    const modeBtns = document.querySelectorAll('[data-login-mode]');
    if (!form || !modeInput || !identifierInput || !modeBtns.length) return;

    function applyMode(nextMode, focusField) {
      const mode = nextMode === 'phone' ? 'phone' : 'email';
      form.dataset.mode = mode;
      modeInput.value = mode;

      modeBtns.forEach((btn) => {
        const active = btn.getAttribute('data-login-mode') === mode;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
      });

      if (labelText) {
        labelText.textContent = mode === 'phone' ? 'Mobile Number' : 'Email Address';
      }

      identifierInput.type = mode === 'phone' ? 'tel' : 'email';
      identifierInput.setAttribute('inputmode', mode === 'phone' ? 'tel' : 'email');
      identifierInput.placeholder = mode === 'phone' ? '10-digit mobile number' : 'you@example.com';

      if (identifierInput.classList.contains('cpt-is-invalid')) {
        validateField(identifierInput, true, false);
      } else {
        identifierInput.setCustomValidity('');
      }

      if (focusField) {
        identifierInput.focus();
      }
    }

    modeBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        applyMode(btn.getAttribute('data-login-mode'), true);
      });
    });

    // Auto-sync visual mode if user enters an email or 10-digit phone directly
    identifierInput.addEventListener('blur', () => {
      const val = identifierInput.value.trim();
      if (!val) return;
      if (val.includes('@') && form.dataset.mode !== 'email') {
        applyMode('email', false);
      } else if (!val.includes('@') && /^[0-9]{10}$/.test(normalizePhoneDigits(val)) && form.dataset.mode !== 'phone') {
        applyMode('phone', false);
      }
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initPasswordToggles();
    initLoginModeToggle();
    initFormValidation();
    initPasswordFeedback();
    initPhotoUploader();
    initAnnouncementModal();
    initResendOtp();
  });
})();
