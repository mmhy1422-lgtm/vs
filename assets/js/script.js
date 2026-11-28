// Study Room Booking System JavaScript
document.addEventListener('DOMContentLoaded', function() {
    const root = document.documentElement;
    const body = document.body;
    const text = window.APP_I18N || {};

    const revealElements = document.querySelectorAll('.reveal-on-scroll');
    if ('IntersectionObserver' in window) {
        const revealObserver = new IntersectionObserver(function(entries, observer) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px' });
        revealElements.forEach(function(element) {
            revealObserver.observe(element);
        });
    } else {
        revealElements.forEach(function(element) {
            element.classList.add('is-visible');
        });
    }

    document.querySelectorAll('a[href^="#"]').forEach(function(link) {
        link.addEventListener('click', function(event) {
            const target = document.querySelector(link.getAttribute('href'));
            if (target) {
                event.preventDefault();
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarOverlay = document.getElementById('sidebarOverlay');
    const themeToggle = document.getElementById('themeToggle');
    const desktopQuery = window.matchMedia('(min-width: 992px)');

    document.querySelectorAll('.alert-success, [data-swal-success]').forEach(function(alert) {
        const message = alert.textContent.trim();
        if (message && window.Swal) {
            Swal.fire({
                toast: true,
                position: 'top',
                icon: 'success',
                title: message,
                showConfirmButton: false,
                timer: 4500,
                timerProgressBar: true
            });
            alert.hidden = true;
        }
    });

    document.addEventListener('submit', function(event) {
        const form = event.target.closest('form[data-confirm]');
        if (!form || form.dataset.confirmed === 'true') {
            return;
        }

        event.preventDefault();
        const submitter = event.submitter;
        const confirmAction = function(confirmed) {
            if (!confirmed) {
                return;
            }
            form.dataset.confirmed = 'true';
            if (submitter && typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitter);
            } else {
                form.submit();
            }
        };

        if (window.Swal) {
            Swal.fire({
                title: form.dataset.confirmTitle || 'هل أنت متأكد؟ / Are you sure?',
                text: form.dataset.confirm,
                icon: form.dataset.confirmIcon || 'warning',
                showCancelButton: true,
                confirmButtonText: form.dataset.confirmButton || 'تأكيد / Confirm',
                cancelButtonText: 'إلغاء / Cancel',
                reverseButtons: true,
                focusCancel: true
            }).then(function(result) {
                confirmAction(result.isConfirmed);
            });
        } else {
            confirmAction(window.confirm(form.dataset.confirm));
        }
    });

    function setTheme(theme) {
        root.dataset.theme = theme;
        localStorage.setItem('study-room-theme', theme);
        if (themeToggle) {
            const isDark = theme === 'dark';
            themeToggle.innerHTML = isDark
                ? '<i class="fas fa-sun"></i>'
                : '<i class="fas fa-moon"></i>';
            themeToggle.setAttribute('aria-label', isDark ? (text.lightMode || 'Enable light mode') : (text.darkMode || 'Enable dark mode'));
            themeToggle.setAttribute('title', isDark ? (text.lightMode || 'Enable light mode') : (text.darkMode || 'Enable dark mode'));
        }
    }

    function setSidebarState(collapsed) {
        body.classList.toggle('sidebar-collapsed', collapsed);
        const sidebar = document.getElementById('appSidebar');
        if (sidebar) {
            sidebar.style.removeProperty('visibility');
            sidebar.style.removeProperty('pointer-events');
            sidebar.style.removeProperty('transform');
        }
        if (sidebarToggle) {
            sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
        }
        localStorage.setItem('study-room-sidebar-collapsed', collapsed ? 'true' : 'false');
    }

    function closeMobileSidebar() {
        body.classList.remove('sidebar-open');
    }

    setTheme(root.dataset.theme === 'dark' ? 'dark' : 'light');
    if (desktopQuery.matches && localStorage.getItem('study-room-sidebar-collapsed') === 'true') {
        setSidebarState(true);
    }

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            if (desktopQuery.matches) {
                setSidebarState(!body.classList.contains('sidebar-collapsed'));
            } else {
                body.classList.toggle('sidebar-open');
                sidebarToggle.setAttribute('aria-expanded', String(body.classList.contains('sidebar-open')));
            }
        });
    }

    if (sidebarOverlay) {
        sidebarOverlay.addEventListener('click', closeMobileSidebar);
    }

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeMobileSidebar();
        }
    });

    if (themeToggle) {
        themeToggle.addEventListener('click', function() {
            setTheme(root.dataset.theme === 'dark' ? 'light' : 'dark');
        });
    }

    document.querySelectorAll('[data-open-notifications]').forEach(function(link) {
        link.addEventListener('click', function(event) {
            const notificationToggle = document.getElementById('notificationToggle');
            if (!notificationToggle || !window.bootstrap) {
                return;
            }
            event.preventDefault();
            window.bootstrap.Dropdown.getOrCreateInstance(notificationToggle).show();
        });
    });

    if (window.QRCode) {
        document.querySelectorAll('[data-qr-code]').forEach(function(container) {
            if (container.dataset.qrToken) {
                new QRCode(container, {
                    text: container.dataset.qrToken,
                    width: 176,
                    height: 176,
                    correctLevel: QRCode.CorrectLevel.M
                });
            }
        });
    }

    const activeSessionTimer = document.getElementById('activeSessionTimer');
    if (activeSessionTimer) {
        const countdown = activeSessionTimer.querySelector('[data-session-countdown]');
        const remainingAtLoad = Number(activeSessionTimer.dataset.remainingSeconds);
        const sessionDeadline = Date.now() + Math.max(0, remainingAtLoad) * 1000;

        function updateSessionCountdown() {
            const remainingSeconds = Math.max(0, Math.floor((sessionDeadline - Date.now()) / 1000));
            if (remainingSeconds === 0) {
                activeSessionTimer.hidden = true;
                return;
            }

            const hours = Math.floor(remainingSeconds / 3600);
            const minutes = Math.floor((remainingSeconds % 3600) / 60);
            const seconds = remainingSeconds % 60;
            countdown.textContent = [hours, minutes, seconds]
                .map((part) => String(part).padStart(2, '0'))
                .join(':');
        }

        updateSessionCountdown();
        window.setInterval(updateSessionCountdown, 1000);
    }

    desktopQuery.addEventListener('change', function(event) {
        closeMobileSidebar();
        if (!event.matches) {
            body.classList.remove('sidebar-collapsed');
        } else {
            setSidebarState(localStorage.getItem('study-room-sidebar-collapsed') === 'true');
        }
    });

    const roomResults = document.getElementById('roomResults');
    const roomSearchInput = document.getElementById('roomSearch');
    const capacityFilter = document.getElementById('capacityFilter');
    const priceFilter = document.getElementById('priceFilter');
    const branchFilter = document.getElementById('branchFilter');
    const roomSearchStatus = document.getElementById('roomSearchStatus');
    const roomFilterToggle = document.getElementById('roomFilterToggle');
    const roomFilterPanel = document.getElementById('roomFilterPanel');
    const roomFilterCount = document.getElementById('roomFilterCount');
    const applyRoomFilters = document.getElementById('applyRoomFilters');
    const resetRoomFilters = document.getElementById('resetRoomFilters');

    if (roomResults && roomSearchInput && capacityFilter && priceFilter && branchFilter && roomSearchStatus) {
        let searchTimer;
        let activeSearch;

        function updateFilterCount() {
            if (!roomFilterCount) {
                return;
            }
            let count = 0;
            if (Number(capacityFilter.value) > 0) count++;
            if (Number(priceFilter.value) < 1000000) count++;
            if (Number(branchFilter.value) > 0) count++;
            roomFilterCount.hidden = count === 0;
            roomFilterCount.textContent = String(count);
        }

        if (roomFilterToggle && roomFilterPanel) {
            roomFilterToggle.addEventListener('click', function() {
                const isOpen = !roomFilterPanel.hidden;
                roomFilterPanel.hidden = isOpen;
                roomFilterToggle.setAttribute('aria-expanded', String(!isOpen));
                roomFilterToggle.classList.toggle('is-active', !isOpen);
            });
        }

        if (applyRoomFilters) {
            applyRoomFilters.addEventListener('click', function() {
                updateFilterCount();
                searchRooms();
                if (roomFilterPanel) {
                    roomFilterPanel.hidden = true;
                }
                if (roomFilterToggle) {
                    roomFilterToggle.setAttribute('aria-expanded', 'false');
                    roomFilterToggle.classList.remove('is-active');
                }
            });
        }

        if (resetRoomFilters) {
            resetRoomFilters.addEventListener('click', function() {
                roomSearchInput.value = '';
                capacityFilter.value = '0';
                priceFilter.value = '1000000';
                branchFilter.value = '0';
                updateFilterCount();
                searchRooms();
            });
        }

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, function(character) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                }[character];
            });
        }

        function renderRooms(rooms) {
            if (rooms.length === 0) {
                roomResults.innerHTML = `<div class="col-12"><div class="alert alert-info">${escapeHtml(text.noMatchingRooms || 'No matching rooms')}</div></div>`;
                return;
            }

            roomResults.innerHTML = rooms.map(function(room) {
                const roomId = encodeURIComponent(String(room.room_id));
                const fallbackImages = [
                    'https://images.unsplash.com/photo-1497366754035-f200968a6e72?auto=format&fit=crop&w=900&q=86',
                    'https://images.unsplash.com/photo-1497366811353-6870744d04b2?auto=format&fit=crop&w=900&q=86',
                    'https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&w=900&q=86'
                ];
                let roomImage = room.image || fallbackImages[(Number(room.room_id) - 1) % fallbackImages.length];
                if (roomImage && roomImage.indexOf('assets/') === 0) {
                    roomImage = (window.APP_BASE_URL || '') + '/' + roomImage;
                }
                return `
                    <div class="col-md-6 col-lg-4 mb-4 room-result">
                        <div class="card room-card h-100">
                            <div class="room-card-image">
                                <img src="${escapeHtml(roomImage)}" alt="${escapeHtml(room.room_name)}" loading="lazy">
                                <span>${escapeHtml(text.available || 'Available')}</span>
                            </div>
                            <div class="card-body">
                                <h5><i class="fas fa-door-open"></i> ${escapeHtml(room.room_name)}</h5>
                                <p><i class="fas fa-users"></i> <strong>${escapeHtml(text.capacity || 'Capacity')}:</strong> ${escapeHtml(room.capacity)} ${escapeHtml(text.people || 'people')}</p>
                                <p><i class="fas fa-map-marker-alt"></i> <strong>${escapeHtml(text.location || 'Location')}:</strong> ${escapeHtml(room.location)}</p>
                                <p><i class="fas fa-code-branch"></i> <strong>${escapeHtml(text.branch || 'Branch')}:</strong> ${escapeHtml(room.branch_name)}</p>
                                <p><i class="fas fa-money-bill-wave"></i> <strong>${escapeHtml(text.price || 'Price')}:</strong> ${escapeHtml(room.price_per_hour)} ${escapeHtml(text.perHour || 'EGP/hour')}</p>
                            </div>
                            <div class="card-footer">
                                <div class="room-card-actions">
                                    <a href="room_details.php?id=${roomId}" class="btn btn-outline-primary"><i class="fas fa-eye"></i> ${escapeHtml(text.viewDetails || 'View details')}</a>
                                    <a href="reserve.php?id=${roomId}" class="btn btn-primary"><i class="fas fa-calendar-plus"></i> ${escapeHtml(text.reserveRoom || 'Reserve room')}</a>
                                </div>
                            </div>
                        </div>
                    </div>`;
            }).join('');
        }

        async function searchRooms() {
            if (activeSearch) {
                activeSearch.abort();
            }
            activeSearch = new AbortController();
            roomSearchStatus.textContent = text.searching || 'Searching...';

            const params = new URLSearchParams({
                q: roomSearchInput.value.trim(),
                capacity: capacityFilter.value || '0',
                max_price: priceFilter.value || '1000000',
                branch_id: branchFilter.value || '0'
            });

            try {
                const response = await fetch(`${roomResults.dataset.searchUrl}?${params}`, {
                    headers: { Accept: 'application/json' },
                    signal: activeSearch.signal
                });
                const data = await response.json();
                if (!response.ok) {
                    throw new Error(data.error || 'Room search failed');
                }
                renderRooms(data.rooms);
                roomSearchStatus.textContent = `${data.rooms.length} ${text.matchingRooms || 'rooms'}`;
            } catch (error) {
                if (error.name !== 'AbortError') {
                    roomSearchStatus.textContent = text.searchFailed || 'Could not load rooms. Try again.';
                }
            }
        }

        function scheduleRoomSearch() {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(searchRooms, 250);
        }

        roomSearchInput.addEventListener('input', scheduleRoomSearch);
        capacityFilter.addEventListener('input', function() {
            updateFilterCount();
            scheduleRoomSearch();
        });
        priceFilter.addEventListener('input', function() {
            updateFilterCount();
            scheduleRoomSearch();
        });
        branchFilter.addEventListener('change', function() {
            updateFilterCount();
            scheduleRoomSearch();
        });
        updateFilterCount();
        searchRooms();
    }

    const bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        const dateInput = document.getElementById('bookingDate');
        const durationSelect = document.getElementById('bookingDuration');
        const slotsGrid = document.getElementById('timeSlotsGrid');
        const slotsStatus = document.getElementById('timeSlotsStatus');
        const selectedStart = document.getElementById('selectedStartTime');
        const selectedEnd = document.getElementById('selectedEndTime');
        const selectionSummary = document.getElementById('slotSelectionSummary');
        const continueButton = document.getElementById('continueBooking');
        const backButton = document.getElementById('backToSlots');
        const formAction = document.getElementById('bookingFormAction');
        const waitlistPanel = document.getElementById('waitlistPanel');
        const waitlistSummary = document.getElementById('waitlistSelectionSummary');
        const joinWaitlistButton = document.getElementById('joinWaitlistButton');
        const stepPanels = bookingForm.querySelectorAll('[data-step-panel]');
        const stepIndicators = document.querySelectorAll('[data-step-indicator]');
        let slotsRequest;

        function showBookingStep(step) {
            stepPanels.forEach(function(panel) {
                panel.hidden = panel.dataset.stepPanel !== String(step);
            });
            stepIndicators.forEach(function(indicator) {
                indicator.classList.toggle('is-active', indicator.dataset.stepIndicator === String(step));
                indicator.classList.toggle('is-complete', Number(indicator.dataset.stepIndicator) < step);
            });
        }

        function clearSlotSelection() {
            selectedStart.value = '';
            selectedEnd.value = '';
            selectionSummary.textContent = '';
            formAction.value = 'booking';
            waitlistPanel.hidden = true;
            waitlistSummary.textContent = '';
            continueButton.disabled = true;
            slotsGrid.querySelectorAll('.time-slot-button').forEach(function(button) {
                button.classList.remove('selected');
                button.setAttribute('aria-pressed', 'false');
            });
        }

        async function loadAvailableSlots(preserveSelection = false) {
            if (!preserveSelection) {
                clearSlotSelection();
            }
            slotsGrid.replaceChildren();

            if (!dateInput.value) {
                slotsStatus.textContent = 'اختر تاريخاً لعرض الأوقات المتاحة / Select a date to view available times.';
                return;
            }
            if (slotsRequest) {
                slotsRequest.abort();
            }
            slotsRequest = new AbortController();
            slotsStatus.textContent = 'جارٍ تحميل الأوقات المتاحة... / Loading available times...';

            const params = new URLSearchParams({
                room_id: bookingForm.dataset.roomId,
                date: dateInput.value,
                duration: durationSelect.value
            });

            try {
                const response = await fetch(`${bookingForm.dataset.slotsUrl}?${params}`, {
                    headers: { Accept: 'application/json' },
                    signal: slotsRequest.signal
                });
                const data = await response.json();
                if (!response.ok) {
                    throw new Error(data.error || 'Slot lookup failed');
                }
                if (data.slots.length === 0) {
                    slotsStatus.textContent = 'لا توجد فترات متاحة لهذا التاريخ والمدة / No available slots for this date and duration.';
                    return;
                }

                data.slots.forEach(function(slot) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = slot.available ? 'time-slot-button' : 'time-slot-button is-busy';
                    button.textContent = slot.available
                        ? `${slot.start} – ${slot.end}`
                        : `${slot.start} – ${slot.end} · مشغولة / Busy`;
                    button.setAttribute('aria-pressed', 'false');
                    button.addEventListener('click', function() {
                        clearSlotSelection();
                        selectedStart.value = slot.start;
                        selectedEnd.value = slot.end;
                        if (slot.available) {
                            button.classList.add('selected');
                            button.setAttribute('aria-pressed', 'true');
                            selectionSummary.textContent = `${slot.start} – ${slot.end}`;
                            continueButton.disabled = false;
                        } else {
                            formAction.value = 'waitlist';
                            waitlistPanel.hidden = false;
                            waitlistSummary.textContent = `${dateInput.value} · ${slot.start} – ${slot.end}`;
                            slotsStatus.textContent = 'الفترة مشغولة حالياً. يمكنك الانضمام لقائمة الانتظار / This slot is occupied. You can join the waitlist.';
                        }
                    });
                    slotsGrid.appendChild(button);
                });
                slotsStatus.textContent = data.available_count > 0
                    ? `${data.available_count} فترة متاحة / available slots. الأوقات المشغولة تتيح الانضمام لقائمة الانتظار / Busy slots can be waitlisted.`
                    : 'لا توجد فترات متاحة؛ اختر فترة مشغولة للانضمام إلى قائمة الانتظار / No available slots; choose a busy slot to join the waitlist.';
            } catch (error) {
                if (error.name !== 'AbortError') {
                    slotsStatus.textContent = 'تعذر تحميل الأوقات. حاول مرة أخرى / Could not load times. Try again.';
                }
            }
        }

        dateInput.addEventListener('change', loadAvailableSlots);
        durationSelect.addEventListener('change', loadAvailableSlots);
        loadAvailableSlots(bookingForm.dataset.waitlistSuggested === '1');

        joinWaitlistButton.addEventListener('click', function() {
            formAction.value = 'waitlist';
            maxBuddiesInput.disabled = true;
        });

        continueButton.addEventListener('click', function() {
            if (!dateInput.value || !selectedStart.value || !selectedEnd.value) {
                return;
            }
            const duration = Number(durationSelect.value);
            const price = Number(bookingForm.dataset.hourlyPrice);
            document.getElementById('reviewDate').textContent = dateInput.value;
            document.getElementById('reviewTime').textContent = `${selectedStart.value} – ${selectedEnd.value}`;
            document.getElementById('reviewDuration').textContent = `${duration} ${duration === 1 ? 'ساعة / hour' : 'ساعات / hours'}`;
            document.getElementById('reviewTotal').textContent = (duration * price).toFixed(2);
            showBookingStep(2);
        });

        backButton.addEventListener('click', function() {
            showBookingStep(1);
        });

        bookingForm.addEventListener('submit', function(event) {
            if (!dateInput.value || !selectedStart.value || !selectedEnd.value) {
                event.preventDefault();
                showBookingStep(1);
                slotsStatus.textContent = 'اختر تاريخاً وفترة متاحة قبل المتابعة / Select a date and available slot before continuing.';
            }
        });

        const publicBooking = document.getElementById('publicBooking');
        const maxBuddiesField = document.getElementById('maxBuddiesField');
        const maxBuddiesInput = document.getElementById('maxBuddies');

        function updateBuddyFields() {
            maxBuddiesField.hidden = !publicBooking.checked;
            maxBuddiesInput.disabled = !publicBooking.checked;
            maxBuddiesInput.required = publicBooking.checked;
        }

        publicBooking.addEventListener('change', updateBuddyFields);
        updateBuddyFields();
    }

    // Card number formatting
    const cardNumberInput = document.getElementById('card_number');
    if (cardNumberInput) {
        cardNumberInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\s/g, '').replace(/[^0-9]/gi, '');
            let formattedValue = value.match(/.{1,4}/g)?.join(' ') || value;
            e.target.value = formattedValue;
        });
    }
    
    // Expiry date formatting
    const expiryInput = document.getElementById('expiry');
    if (expiryInput) {
        expiryInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 2) {
                value = value.substring(0, 2) + '/' + value.substring(2, 4);
            }
            e.target.value = value;
        });
    }
    
    // CVV formatting
    const cvvInput = document.getElementById('cvv');
    if (cvvInput) {
        cvvInput.addEventListener('input', function(e) {
            e.target.value = e.target.value.replace(/[^0-9]/g, '');
        });
    }
});
