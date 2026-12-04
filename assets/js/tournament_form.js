// assets/js/tournament_form.js
// Shared interactive behavior & validation for Create and Edit Tournament forms.

(function () {
    const MAX_PRIZES = 20;
    const MAX_ORGANIZERS = 5;

    function initTournamentForm() {
        const form = document.getElementById('createTournamentForm') || document.getElementById('editTournamentForm');
        if (!form || form.dataset.tfBound === '1') return;
        form.dataset.tfBound = '1';

        const isCreate = form.dataset.mode === 'create';

        // Polite screen-reader live region for dynamic DOM updates
        let announcer = document.getElementById('tfLiveAnnouncer');
        if (!announcer) {
            announcer = document.createElement('div');
            announcer.id = 'tfLiveAnnouncer';
            announcer.setAttribute('aria-live', 'polite');
            announcer.className = 'visually-hidden';
            document.body.appendChild(announcer);
        }
        const announce = (msg) => {
            announcer.textContent = '';
            setTimeout(() => { announcer.textContent = msg; }, 50);
        };

        // ─── 1. Date Constraints ──────────────────────────────────────────────────
        const startDateInput = document.getElementById('startDate');
        const endDateInput = document.getElementById('endDate');
        if (startDateInput && endDateInput) {
            if (isCreate) {
                const todayIso = new Date().toISOString().split('T')[0];
                startDateInput.min = todayIso;
            }
            if (startDateInput.value) {
                endDateInput.min = startDateInput.value;
            }
            startDateInput.addEventListener('change', () => {
                endDateInput.min = startDateInput.value;
                if (endDateInput.value && startDateInput.value && endDateInput.value < startDateInput.value) {
                    endDateInput.value = startDateInput.value;
                }
            });
        }

        // ─── 2. Shared Image Cropper Modal + Upload Previews & Cancel (X) ───────────
        const cropModalEl = document.getElementById('tournamentImageCropModal');
        if (cropModalEl && cropModalEl.parentElement !== document.body) {
            document.body.appendChild(cropModalEl);
        }
        const cropImageEl = document.getElementById('tournamentCropImage');
        const cropApplyBtn = document.getElementById('cropApplyBtn');
        const cropRotateLeftBtn = document.getElementById('cropRotateLeftBtn');
        const cropRotateRightBtn = document.getElementById('cropRotateRightBtn');
        const cropResetBtn = document.getElementById('cropResetBtn');
        const cropAspectButtons = cropModalEl ? Array.from(cropModalEl.querySelectorAll('#cropAspectControls [data-aspect]')) : [];

        let activeCropper = null;
        let cropSession = null;
        let cropModalInstance = null;
        const lastCroppedFileMap = new WeakMap();

        function getCropModal() {
            if (!cropModalEl) return null;
            if (!cropModalInstance && typeof window.bootstrap !== 'undefined' && window.bootstrap.Modal) {
                cropModalInstance = window.bootstrap.Modal.getOrCreateInstance(cropModalEl);
            }
            return cropModalInstance;
        }

        function setAspectToolbarActive(aspectValue) {
            cropAspectButtons.forEach((btn) => {
                const raw = btn.dataset.aspect;
                const match = aspectValue === null || Number.isNaN(aspectValue)
                    ? raw === 'free'
                    : Math.abs(parseFloat(raw) - aspectValue) < 0.01;
                btn.classList.toggle('active', match);
            });
        }

        function assignFileToInput(fileInput, fileObj) {
            try {
                if (typeof DataTransfer !== 'undefined') {
                    const dt = new DataTransfer();
                    if (fileObj) dt.items.add(fileObj);
                    fileInput.files = dt.files;
                    return;
                }
            } catch (err) {
                // Fallback for synthetic DOM/legacy environments
            }
            if (!fileObj) {
                fileInput.value = '';
            }
        }

        function clearInputFiles(fileInput) {
            lastCroppedFileMap.delete(fileInput);
            fileInput.value = '';
            assignFileToInput(fileInput, null);
        }

        if (cropModalEl && cropImageEl) {
            cropModalEl.addEventListener('shown.bs.modal', () => {
                if (!cropSession || typeof window.Cropper === 'undefined') return;
                if (activeCropper) {
                    activeCropper.destroy();
                    activeCropper = null;
                }
                const ratio = cropSession.aspectRatio;
                activeCropper = new window.Cropper(cropImageEl, {
                    aspectRatio: ratio === null ? NaN : ratio,
                    viewMode: 1,
                    autoCropArea: 0.9,
                    responsive: true,
                    background: false,
                });
                setAspectToolbarActive(ratio === null ? NaN : ratio);
            });

            cropModalEl.addEventListener('hidden.bs.modal', () => {
                if (activeCropper) {
                    activeCropper.destroy();
                    activeCropper = null;
                }
                if (cropSession && !cropSession.applied) {
                    const prevCropped = lastCroppedFileMap.get(cropSession.input) || null;
                    if (prevCropped) {
                        assignFileToInput(cropSession.input, prevCropped);
                    } else {
                        cropSession.input.value = '';
                        assignFileToInput(cropSession.input, null);
                    }
                    if (typeof cropSession.onCancel === 'function') {
                        cropSession.onCancel();
                    }
                }
                cropImageEl.src = '';
                cropSession = null;
            });

            cropAspectButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const raw = btn.dataset.aspect;
                    const ratio = raw === 'free' ? NaN : parseFloat(raw);
                    if (activeCropper) {
                        activeCropper.setAspectRatio(ratio);
                    }
                    setAspectToolbarActive(ratio);
                });
            });

            if (cropRotateLeftBtn) {
                cropRotateLeftBtn.addEventListener('click', () => activeCropper && activeCropper.rotate(-90));
            }
            if (cropRotateRightBtn) {
                cropRotateRightBtn.addEventListener('click', () => activeCropper && activeCropper.rotate(90));
            }
            if (cropResetBtn) {
                cropResetBtn.addEventListener('click', () => activeCropper && activeCropper.reset());
            }

            if (cropApplyBtn) {
                cropApplyBtn.addEventListener('click', () => {
                    if (!cropSession || !activeCropper) return;
                    const session = cropSession;
                    const mime = (session.mimeType === 'image/png' || session.mimeType === 'image/webp' || session.mimeType === 'image/gif')
                        ? 'image/png'
                        : 'image/jpeg';
                    const ext = mime === 'image/png' ? 'png' : 'jpg';
                    const canvas = activeCropper.getCroppedCanvas({
                        width: session.outWidth,
                        height: session.outHeight,
                        imageSmoothingEnabled: true,
                        imageSmoothingQuality: 'high',
                    });
                    if (!canvas) return;

                    const applyResult = (blob, previewUrl) => {
                        const croppedName = `${session.prefix}_${Date.now()}.${ext}`;
                        const croppedFile = new File([blob], croppedName, { type: mime });
                        lastCroppedFileMap.set(session.input, croppedFile);
                        assignFileToInput(session.input, croppedFile);
                        session.applied = true;
                        if (typeof session.onApply === 'function') {
                            session.onApply(previewUrl);
                        }
                        const modal = getCropModal();
                        if (modal) modal.hide();
                    };

                    if (typeof canvas.toBlob === 'function') {
                        canvas.toBlob((blob) => {
                            if (!blob) return;
                            const reader = new FileReader();
                            reader.onload = (ev) => applyResult(blob, ev.target.result);
                            reader.readAsDataURL(blob);
                        }, mime, 0.92);
                    }
                });
            }
        }

        function handleSelectedImageForCrop(fileInput, config) {
            if (!fileInput.files || !fileInput.files[0]) return;
            const file = fileInput.files[0];

            if (!file.type || !file.type.startsWith('image/')) {
                alert('Please select a valid image file (JPG, PNG, WEBP, GIF, BMP).');
                clearInputFiles(fileInput);
                return;
            }

            if (config.maxBytes && file.size > config.maxBytes * 2) {
                const maxMb = Math.round(config.maxBytes / (1024 * 1024));
                alert(`Selected image is very large. Please pick an image closer to ${maxMb}MB.`);
            }

            const reader = new FileReader();
            reader.onload = (ev) => {
                const dataUrl = ev.target.result;
                const modal = getCropModal();
                if (!modal || !cropImageEl || typeof window.Cropper === 'undefined') {
                    if (typeof config.onApply === 'function') {
                        config.onApply(dataUrl);
                    }
                    return;
                }

                cropSession = {
                    input: fileInput,
                    mimeType: file.type,
                    prefix: config.prefix || 'cropped',
                    aspectRatio: config.aspectRatio,
                    outWidth: config.outWidth || 600,
                    outHeight: config.outHeight || 600,
                    applied: false,
                    onApply: config.onApply,
                    onCancel: config.onCancel,
                };
                cropImageEl.src = dataUrl;
                modal.show();
            };
            reader.readAsDataURL(file);
        }

        function bindTournamentMediaUpload({ inputId, previewId, placeholderId, clearBtnId, removeFlagId, aspectRatio, outWidth, outHeight, maxBytes, prefix }) {
            const input = document.getElementById(inputId);
            const preview = document.getElementById(previewId);
            const placeholder = document.getElementById(placeholderId);
            const clearBtn = document.getElementById(clearBtnId);
            const removeFlag = document.getElementById(removeFlagId);
            if (!input || !preview || !placeholder) return;

            const img = preview.querySelector('img');
            let savedSrc = preview.dataset.savedSrc || '';
            let currentPreviewSrc = (!preview.classList.contains('d-none') && img.getAttribute('src')) ? img.getAttribute('src') : '';

            function showPreview(src) {
                currentPreviewSrc = src;
                img.src = src;
                preview.classList.remove('d-none');
                placeholder.classList.add('d-none');
                if (clearBtn) clearBtn.classList.remove('d-none');
                if (removeFlag) removeFlag.value = '0';
            }

            function clearMedia(markRemoved) {
                clearInputFiles(input);
                currentPreviewSrc = '';
                img.src = '';
                preview.classList.add('d-none');
                placeholder.classList.remove('d-none');
                if (clearBtn) clearBtn.classList.add('d-none');
                if (removeFlag) {
                    removeFlag.value = markRemoved ? '1' : '0';
                }
                if (markRemoved) {
                    savedSrc = '';
                }
            }

            input.addEventListener('change', () => {
                if (!input.files || !input.files[0]) return;
                handleSelectedImageForCrop(input, {
                    aspectRatio,
                    outWidth,
                    outHeight,
                    maxBytes,
                    prefix,
                    onApply: (croppedUrl) => showPreview(croppedUrl),
                    onCancel: () => {
                        const prevSrc = currentPreviewSrc || ((removeFlag && removeFlag.value !== '1') ? savedSrc : '');
                        if (prevSrc) {
                            showPreview(prevSrc);
                        } else {
                            clearMedia(removeFlag ? removeFlag.value === '1' : false);
                        }
                    },
                });
            });

            if (clearBtn) {
                clearBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    clearMedia(true);
                    announce(`${prefix} image removed. You can select another image before saving.`);
                });
            }
        }

        bindTournamentMediaUpload({
            inputId: 'tournamentLogo',
            previewId: 'logoPreview',
            placeholderId: 'uploadPlaceholder',
            clearBtnId: 'clearLogoBtn',
            removeFlagId: 'removeTournamentLogoFlag',
            aspectRatio: 1,
            outWidth: 600,
            outHeight: 600,
            maxBytes: 2 * 1024 * 1024,
            prefix: 'logo',
        });

        bindTournamentMediaUpload({
            inputId: 'tournamentBanner',
            previewId: 'bannerPreview',
            placeholderId: 'bannerPlaceholder',
            clearBtnId: 'clearBannerBtn',
            removeFlagId: 'removeTournamentBannerFlag',
            aspectRatio: 3,
            outWidth: 1200,
            outHeight: 400,
            maxBytes: 5 * 1024 * 1024,
            prefix: 'banner',
        });

        // ─── 3. Typeable Comboboxes (Format, Overs, Ground Type) ──────────────────
        const allComboboxes = Array.from(form.querySelectorAll('.combobox-wrapper'));

        function setComboboxState(wrapper, isOpen) {
            const menu = wrapper.querySelector('.combobox-menu');
            const input = wrapper.querySelector('.combobox-input');
            const toggle = wrapper.querySelector('.combobox-toggle');
            wrapper.classList.toggle('is-open', isOpen);
            if (menu) menu.hidden = !isOpen;
            if (input) input.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            if (toggle) toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            if (!isOpen) {
                wrapper.querySelectorAll('.combobox-option').forEach((opt) => opt.classList.remove('active'));
            }
        }

        function closeAllComboboxes(exceptWrapper = null) {
            allComboboxes.forEach((wrapper) => {
                if (wrapper === exceptWrapper) return;
                setComboboxState(wrapper, false);
            });
        }

        allComboboxes.forEach((wrapper) => {
            const input = wrapper.querySelector('.combobox-input');
            const toggle = wrapper.querySelector('.combobox-toggle');
            const menu = wrapper.querySelector('.combobox-menu');
            const options = Array.from(wrapper.querySelectorAll('.combobox-option'));
            if (!input || !toggle || !menu) return;

            let activeIndex = -1;
            let skipNextFocusOpen = false;
            const isOvers = wrapper.dataset.combobox === 'overs';

            function normalizeCompare(raw) {
                const trimmed = String(raw || '').trim().toLowerCase();
                if (!isOvers) return trimmed;
                const m = trimmed.match(/^(\d+)\s*(?:overs?)?$/i);
                return m ? m[1] : trimmed;
            }

            function syncSelectedMarker() {
                const currentVal = normalizeCompare(input.value);
                options.forEach((opt) => {
                    const optVal = normalizeCompare(opt.dataset.value || '');
                    opt.classList.toggle('selected-check', currentVal !== '' && optVal === currentVal);
                });
            }

            function filterOptions(showAll = false) {
                const q = showAll ? '' : input.value.trim().toLowerCase();
                let visibleCount = 0;
                options.forEach((opt) => {
                    const val = (opt.dataset.value || '').toLowerCase();
                    const label = (opt.dataset.label || opt.textContent || '').toLowerCase();
                    const matches = q === '' || val.includes(q) || label.includes(q);
                    opt.hidden = !matches;
                    if (matches) visibleCount++;
                });
                syncSelectedMarker();
                return visibleCount > 0;
            }

            function openMenu(showAll = false) {
                closeAllComboboxes(wrapper);
                const hasItems = filterOptions(showAll);
                activeIndex = -1;
                setComboboxState(wrapper, hasItems);
            }

            function closeMenu() {
                activeIndex = -1;
                setComboboxState(wrapper, false);
            }

            function selectOption(opt) {
                input.value = opt.dataset.value || '';
                input.classList.remove('is-invalid');
                input.setCustomValidity('');
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                syncSelectedMarker();
                closeMenu();
                skipNextFocusOpen = true;
                input.focus();
            }

            // Prevent toggle button click from stealing focus & triggering blur race
            toggle.addEventListener('mousedown', (e) => {
                e.preventDefault();
            });

            toggle.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                if (wrapper.classList.contains('is-open')) {
                    closeMenu();
                } else {
                    skipNextFocusOpen = true;
                    openMenu(true);
                    input.focus();
                }
            });

            input.addEventListener('focus', () => {
                if (skipNextFocusOpen) {
                    skipNextFocusOpen = false;
                    return;
                }
                openMenu(true);
            });

            input.addEventListener('click', () => {
                if (!wrapper.classList.contains('is-open')) {
                    openMenu(true);
                }
            });

            wrapper.addEventListener('focusout', () => {
                setTimeout(() => {
                    if (!wrapper.contains(document.activeElement)) {
                        closeMenu();
                    }
                }, 120);
            });

            input.addEventListener('input', () => {
                input.classList.remove('is-invalid');
                input.setCustomValidity('');
                openMenu(false);
            });

            input.addEventListener('keydown', (e) => {
                if (e.isComposing) return;
                const visibleOptions = options.filter((o) => !o.hidden);

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (!wrapper.classList.contains('is-open')) {
                        openMenu(true);
                    } else if (visibleOptions.length > 0) {
                        activeIndex = (activeIndex + 1) % visibleOptions.length;
                    }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (wrapper.classList.contains('is-open') && visibleOptions.length > 0) {
                        activeIndex = activeIndex <= 0 ? visibleOptions.length - 1 : activeIndex - 1;
                    }
                } else if (e.key === 'Enter' && wrapper.classList.contains('is-open') && activeIndex >= 0 && visibleOptions[activeIndex]) {
                    e.preventDefault();
                    selectOption(visibleOptions[activeIndex]);
                    return;
                } else if (e.key === 'Escape') {
                    closeMenu();
                    return;
                } else if (e.key === 'Tab') {
                    closeMenu();
                    return;
                }

                options.forEach((o) => o.classList.remove('active'));
                if (activeIndex >= 0 && visibleOptions[activeIndex]) {
                    visibleOptions[activeIndex].classList.add('active');
                    visibleOptions[activeIndex].scrollIntoView({ block: 'nearest' });
                }
            });

            options.forEach((opt) => {
                opt.addEventListener('mousedown', (e) => {
                    e.preventDefault();
                });
                opt.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    selectOption(opt);
                });
            });

            syncSelectedMarker();
        });

        document.addEventListener('pointerdown', (e) => {
            if (!e.target.closest('.combobox-wrapper')) {
                closeAllComboboxes();
            }
        });

        // ─── 4. Dynamic Prize Structure ───────────────────────────────────────────
        const prizeCountInput = document.getElementById('prizeCount');
        const prizeDynamicWrapper = document.getElementById('prizeDynamicWrapper');
        const prizeInputsContainer = document.getElementById('prizeInputsContainer');
        const prizeTotalBadge = document.getElementById('prizeTotalBadge');
        const prizeCountGroup = prizeCountInput ? prizeCountInput.closest('.field-group') : null;
        const prizeCountFeedback = prizeCountGroup ? prizeCountGroup.querySelector('.invalid-feedback') : null;
        const prizeAmountCache = new Map();

        function ordinalSuffix(num) {
            const mod100 = num % 100;
            if (mod100 >= 11 && mod100 <= 13) return `${num}th`;
            switch (num % 10) {
                case 1: return `${num}st`;
                case 2: return `${num}nd`;
                case 3: return `${num}rd`;
                default: return `${num}th`;
            }
        }

        function snapshotPrizeCache() {
            if (!prizeInputsContainer) return;
            prizeInputsContainer.querySelectorAll('.prize-amount-input').forEach((inp, idx) => {
                prizeAmountCache.set(idx + 1, inp.value);
            });
        }

        function updatePrizeTotal() {
            if (!prizeTotalBadge || !prizeInputsContainer) return;
            snapshotPrizeCache();
            const inputs = prizeInputsContainer.querySelectorAll('.prize-amount-input');
            let total = 0;
            inputs.forEach((inp) => {
                const val = parseFloat(inp.value);
                if (!Number.isNaN(val) && val >= 0) total += val;
            });
            prizeTotalBadge.textContent = `Total: ₹${total.toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
        }

        function buildPrizeRow(pos, value) {
            const ord = ordinalSuffix(pos);

            const col = document.createElement('div');
            col.className = 'col-12 field-group prize-row';

            const label = document.createElement('label');
            label.className = 'form-label small mb-1';
            label.setAttribute('for', `prizeAmount${pos}`);
            label.appendChild(document.createTextNode(`${ord} Prize Amount (₹) `));
            const reqStar = document.createElement('span');
            reqStar.className = 'text-danger';
            reqStar.textContent = '*';
            label.appendChild(reqStar);

            const group = document.createElement('div');
            group.className = 'input-group';

            const iconSpan = document.createElement('span');
            iconSpan.className = 'input-group-text';
            const icon = document.createElement('i');
            icon.className = 'fas fa-trophy';
            icon.setAttribute('aria-hidden', 'true');
            iconSpan.appendChild(icon);

            const inp = document.createElement('input');
            inp.type = 'number';
            inp.className = 'form-control prize-amount-input';
            inp.id = `prizeAmount${pos}`;
            inp.name = 'prize_amounts[]';
            inp.min = '0';
            inp.step = '0.01';
            inp.inputMode = 'decimal';
            inp.required = true;
            inp.placeholder = `Enter ${ord} prize amount`;
            inp.value = value;
            inp.addEventListener('input', () => {
                inp.classList.remove('is-invalid');
                updatePrizeTotal();
            });

            const feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            feedback.textContent = `Please enter a valid ${ord} prize amount.`;

            group.appendChild(iconSpan);
            group.appendChild(inp);
            col.appendChild(label);
            col.appendChild(group);
            col.appendChild(feedback);
            return col;
        }

        function renderPrizeInputs() {
            if (!prizeCountInput || !prizeDynamicWrapper || !prizeInputsContainer) return;

            snapshotPrizeCache();
            const raw = prizeCountInput.value.trim();

            if (raw === '' || raw === '0') {
                prizeCountInput.classList.remove('is-invalid');
                prizeCountInput.setCustomValidity('');
                prizeInputsContainer.innerHTML = '';
                prizeDynamicWrapper.classList.add('d-none');
                prizeTotalBadge.textContent = 'Total: ₹0';
                return;
            }

            const count = Number(raw);
            if (!Number.isInteger(count) || count < 0 || count > MAX_PRIZES) {
                const msg = `Please enter a whole number between 0 and ${MAX_PRIZES}.`;
                prizeCountInput.classList.add('is-invalid');
                prizeCountInput.setCustomValidity(msg);
                if (prizeCountFeedback) prizeCountFeedback.textContent = msg;
                return;
            }

            prizeCountInput.classList.remove('is-invalid');
            prizeCountInput.setCustomValidity('');

            const existingRows = prizeInputsContainer.querySelectorAll('.prize-amount-input').length;
            if (existingRows === count) {
                prizeDynamicWrapper.classList.remove('d-none');
                return;
            }

            prizeInputsContainer.innerHTML = '';
            for (let pos = 1; pos <= count; pos++) {
                const cached = prizeAmountCache.has(pos) ? prizeAmountCache.get(pos) : '';
                prizeInputsContainer.appendChild(buildPrizeRow(pos, cached));
            }

            prizeDynamicWrapper.classList.remove('d-none');
            updatePrizeTotal();
        }

        if (prizeCountInput && prizeInputsContainer) {
            // Seed cache from initial PHP-rendered inputs (Edit mode or validation reload)
            prizeInputsContainer.querySelectorAll('.prize-amount-input').forEach((inp, idx) => {
                prizeAmountCache.set(idx + 1, inp.value);
                inp.addEventListener('input', () => {
                    inp.classList.remove('is-invalid');
                    updatePrizeTotal();
                });
            });

            ['input', 'change', 'keyup'].forEach((evt) => {
                prizeCountInput.addEventListener(evt, renderPrizeInputs);
            });
            updatePrizeTotal();
        }

        // ─── 5. Organizer Details Repeater (Max 5) ────────────────────────────────
        const addOrgCheckbox = document.getElementById('addOrganizerCheckbox');
        const orgPanel = document.getElementById('organizerDetailsPanel');
        const addOrgBtn = document.getElementById('addOrganizerBtn');
        const orgList = document.getElementById('organizerList');
        const orgCountBadge = document.getElementById('organizerCountBadge');
        const orgLimitNote = document.getElementById('organizerLimitNote');

        function updateOrganizerRowMetadata() {
            if (!orgList) return;
            const rows = Array.from(orgList.querySelectorAll('[data-organizer-row]'));
            rows.forEach((row, idx) => {
                const num = idx + 1;
                const title = row.querySelector('.organizer-row-title');
                if (title) title.textContent = `Organizer #${num}`;

                const imgInput = row.querySelector('.organizer-image-input');
                const imgLabel = imgInput ? imgInput.closest('.col-md-4')?.querySelector('label') : null;
                if (imgInput) imgInput.id = `orgImage${num}`;
                if (imgLabel) imgLabel.setAttribute('for', `orgImage${num}`);

                const nameInput = row.querySelector('.organizer-name-input');
                const nameLabel = nameInput ? nameInput.closest('.field-group')?.querySelector('label') : null;
                if (nameInput) nameInput.id = `orgName${num}`;
                if (nameLabel) nameLabel.setAttribute('for', `orgName${num}`);

                const mobileInput = row.querySelector('.organizer-mobile-input');
                const mobileLabel = mobileInput ? mobileInput.closest('.field-group')?.querySelector('label') : null;
                if (mobileInput) mobileInput.id = `orgMobile${num}`;
                if (mobileLabel) mobileLabel.setAttribute('for', `orgMobile${num}`);
            });

            const count = rows.length;
            if (orgCountBadge) orgCountBadge.textContent = `${count} / ${MAX_ORGANIZERS} Organizers`;
            if (addOrgBtn) addOrgBtn.disabled = count >= MAX_ORGANIZERS;
            if (orgLimitNote) orgLimitNote.classList.toggle('d-none', count < MAX_ORGANIZERS);
        }

        function bindOrganizerRowEvents(row) {
            const fileInput = row.querySelector('.organizer-image-input');
            const imgPreview = row.querySelector('.organizer-avatar-preview');
            const placeholder = row.querySelector('.organizer-avatar-placeholder');
            const clearBtn = row.querySelector('.clear-org-photo-btn');
            const removeFlag = row.querySelector('.organizer-remove-img-flag');
            const removeRowBtn = row.querySelector('.remove-organizer-btn');

            if (fileInput && imgPreview && placeholder) {
                let savedSrc = imgPreview.dataset.savedSrc || '';
                let currentOrgSrc = (!imgPreview.classList.contains('d-none') && imgPreview.getAttribute('src')) ? imgPreview.getAttribute('src') : '';

                const showOrgPreview = (src) => {
                    currentOrgSrc = src;
                    imgPreview.src = src;
                    imgPreview.classList.remove('d-none');
                    placeholder.classList.add('d-none');
                    if (clearBtn) clearBtn.classList.remove('d-none');
                    if (removeFlag) removeFlag.value = '0';
                };

                const clearOrgPreview = (markRemoved) => {
                    clearInputFiles(fileInput);
                    currentOrgSrc = '';
                    imgPreview.src = '';
                    imgPreview.classList.add('d-none');
                    placeholder.classList.remove('d-none');
                    if (clearBtn) clearBtn.classList.add('d-none');
                    if (removeFlag) removeFlag.value = markRemoved ? '1' : '0';
                    if (markRemoved) savedSrc = '';
                };

                fileInput.addEventListener('change', () => {
                    if (!fileInput.files || !fileInput.files[0]) return;
                    handleSelectedImageForCrop(fileInput, {
                        aspectRatio: 1,
                        outWidth: 500,
                        outHeight: 500,
                        maxBytes: 2 * 1024 * 1024,
                        prefix: 'organizer',
                        onApply: (croppedUrl) => showOrgPreview(croppedUrl),
                        onCancel: () => {
                            const prevSrc = currentOrgSrc || ((removeFlag && removeFlag.value !== '1') ? savedSrc : '');
                            if (prevSrc) {
                                showOrgPreview(prevSrc);
                            } else {
                                clearOrgPreview(removeFlag ? removeFlag.value === '1' : false);
                            }
                        },
                    });
                });

                if (clearBtn) {
                    clearBtn.addEventListener('click', (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        clearOrgPreview(true);
                        announce('Organizer photo removed.');
                    });
                }
            }

            if (removeRowBtn) {
                removeRowBtn.addEventListener('click', () => {
                    row.remove();
                    const remaining = orgList ? orgList.querySelectorAll('[data-organizer-row]').length : 0;
                    if (remaining === 0 && addOrgCheckbox) {
                        addOrgCheckbox.checked = false;
                        syncOrganizerPanelVisibility();
                        announce('All organizers removed.');
                    } else {
                        updateOrganizerRowMetadata();
                        announce('Organizer removed.');
                    }
                });
            }
        }

        function createOrganizerRow() {
            const num = orgList.querySelectorAll('[data-organizer-row]').length + 1;
            const row = document.createElement('div');
            row.className = 'organizer-card';
            row.setAttribute('data-organizer-row', '');
            row.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-dark organizer-row-title">Organizer #${num}</h6>
                    <button type="button" class="btn btn-sm btn-outline-danger btn-org-remove rounded-pill px-3 remove-organizer-btn">
                        <i class="fas fa-trash-alt me-1"></i> Remove
                    </button>
                </div>
                <input type="hidden" name="organizer_existing_id[]" value="0">
                <input type="hidden" name="organizer_remove_image[]" value="0" class="organizer-remove-img-flag">
                <div class="row g-3 align-items-start">
                    <div class="col-md-4">
                        <label class="form-label small" for="orgImage${num}">Organizer Profile Image</label>
                        <div class="d-flex align-items-center gap-3">
                            <div class="organizer-avatar-box">
                                <img src="" alt="Organizer profile preview" class="organizer-avatar-preview d-none" data-saved-src="">
                                <div class="organizer-avatar-placeholder"><i class="fas fa-user" aria-hidden="true"></i></div>
                                <button type="button" class="btn-clear-media btn-clear-org-x clear-org-photo-btn d-none"
                                    title="Cancel / remove photo" aria-label="Remove organizer photo">
                                    <i class="fas fa-times" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="flex-grow-1">
                                <input type="file" class="form-control form-control-sm organizer-image-input"
                                    id="orgImage${num}" name="organizer_images[]"
                                    accept="image/jpeg,image/png,image/gif,image/webp,image/jfif,image/bmp">
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 field-group">
                        <label class="form-label small" for="orgName${num}">Organizer Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control organizer-name-input"
                            id="orgName${num}" name="organizer_names[]" maxlength="150"
                            placeholder="Enter organizer name" required>
                        <div class="invalid-feedback">Please enter organizer name.</div>
                    </div>
                    <div class="col-md-4 field-group">
                        <label class="form-label small" for="orgMobile${num}">Mobile Number <span class="text-danger">*</span></label>
                        <input type="tel" class="form-control organizer-mobile-input"
                            id="orgMobile${num}" name="organizer_mobiles[]" inputmode="tel"
                            maxlength="20" pattern="\\+?[0-9\\s\\-]{10,19}"
                            placeholder="e.g. 9876543210" required>
                        <div class="invalid-feedback">Please enter a valid 10–15 digit mobile number.</div>
                    </div>
                </div>
            `;
            bindOrganizerRowEvents(row);
            return row;
        }

        function syncOrganizerPanelVisibility() {
            if (!addOrgCheckbox || !orgPanel || !orgList) return;
            const enabled = addOrgCheckbox.checked;
            addOrgCheckbox.setAttribute('aria-expanded', enabled ? 'true' : 'false');
            orgPanel.classList.toggle('d-none', !enabled);

            if (enabled && orgList.querySelectorAll('[data-organizer-row]').length === 0) {
                orgList.appendChild(createOrganizerRow());
            }

            orgList.querySelectorAll('input').forEach((el) => {
                el.disabled = !enabled;
            });

            updateOrganizerRowMetadata();
        }

        if (orgList) {
            orgList.querySelectorAll('[data-organizer-row]').forEach(bindOrganizerRowEvents);
            updateOrganizerRowMetadata();
        }

        if (addOrgCheckbox) {
            addOrgCheckbox.addEventListener('change', syncOrganizerPanelVisibility);
            // Ensure panel visibility matches checkbox state on page load or BFCache restore
            syncOrganizerPanelVisibility();
        }

        if (addOrgBtn && orgList) {
            addOrgBtn.addEventListener('click', () => {
                const count = orgList.querySelectorAll('[data-organizer-row]').length;
                if (count >= MAX_ORGANIZERS) return;
                const newRow = createOrganizerRow();
                orgList.appendChild(newRow);
                updateOrganizerRowMetadata();
                newRow.querySelector('.organizer-name-input')?.focus();
                announce(`Organizer #${count + 1} added.`);
            });
        }

        // ─── 6. Unified Form Validation & Submit State ────────────────────────────
        form.addEventListener('submit', (e) => {
            const yearInput = document.getElementById('tournamentYear');
            if (yearInput) {
                const rawYear = yearInput.value.trim();
                yearInput.value = rawYear;
                const yearNum = /^\d{4}$/.test(rawYear) ? parseInt(rawYear, 10) : NaN;
                if (Number.isNaN(yearNum) || yearNum < 1900 || yearNum > 2100) {
                    yearInput.setCustomValidity('Please enter a valid 4-digit year (1900–2100).');
                } else {
                    yearInput.setCustomValidity('');
                }
            }

            const oversInput = document.getElementById('oversInput');
            if (oversInput) {
                const match = oversInput.value.trim().match(/^(\d+)\s*(?:overs?)?$/i);
                const oversNum = match ? parseInt(match[1], 10) : NaN;
                if (!match || Number.isNaN(oversNum) || oversNum < 1 || oversNum > 500) {
                    oversInput.setCustomValidity('Please enter a valid number of overs between 1 and 500.');
                } else {
                    oversInput.setCustomValidity('');
                }
            }

            if (addOrgCheckbox && addOrgCheckbox.checked && orgList) {
                orgList.querySelectorAll('.organizer-mobile-input').forEach((mob) => {
                    const digits = mob.value.replace(/\D/g, '');
                    if (digits.length < 10 || digits.length > 15) {
                        mob.setCustomValidity('Please enter a valid 10–15 digit mobile number.');
                    } else {
                        mob.setCustomValidity('');
                    }
                });
            }

            if (!form.checkValidity()) {
                e.preventDefault();
                e.stopPropagation();
                form.classList.add('was-validated');
                const firstInvalid = form.querySelector(':invalid');
                if (firstInvalid) firstInvalid.focus();
                return;
            }

            if (startDateInput && endDateInput) {
                const startDate = new Date(startDateInput.value + 'T00:00:00');
                const endDate = new Date(endDateInput.value + 'T00:00:00');
                if (isCreate) {
                    const today = new Date();
                    today.setHours(0, 0, 0, 0);
                    if (startDate < today) {
                        e.preventDefault();
                        alert('Start date cannot be in the past.');
                        startDateInput.focus();
                        return;
                    }
                }
                if (endDate < startDate) {
                    e.preventDefault();
                    alert('End date must be after start date.');
                    endDateInput.focus();
                    return;
                }
            }

            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) {
                const originalHtml = submitBtn.innerHTML;
                submitBtn.innerHTML = isCreate
                    ? '<i class="fas fa-spinner fa-spin me-1"></i>Creating...'
                    : '<i class="fas fa-spinner fa-spin me-1"></i>Updating...';
                submitBtn.disabled = true;
                setTimeout(() => {
                    submitBtn.innerHTML = originalHtml;
                    submitBtn.disabled = false;
                }, 10000);
            }
        });

        form.addEventListener('input', (e) => {
            if (e.target.matches('#tournamentYear, .organizer-mobile-input, #oversInput, #prizeCount')) {
                e.target.classList.remove('is-invalid');
                e.target.setCustomValidity('');
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTournamentForm);
    } else {
        initTournamentForm();
    }
    window.addEventListener('pageshow', initTournamentForm);
})();
