/**
 * Interactive Calendar Date Picker & Slot Conflict Engine
 * - Prevents selecting any date in the past (< today)
 * - Prevents selecting any date that is already booked or on the dentist's day off
 * - Displays time slots with instant visual lock for booked slots
 */
document.addEventListener('DOMContentLoaded', () => {
    const serviceSelect   = document.getElementById('service_id');
    const dentistSelect   = document.getElementById('dentist_id');
    const dateInput       = document.getElementById('appointment_date');
    const calendarBox     = document.getElementById('calendarContainer');
    const slotsContainer  = document.getElementById('slotsContainer');
    const hiddenStartTime = document.getElementById('selected_start_time');
    const submitBtn       = document.getElementById('submitBtn');

    const apiUrl = slotsContainer?.dataset.apiUrl || '../api/slots.php';
    let todayStr = calendarBox?.dataset.today || new Date().toISOString().slice(0, 10);

    let bookedDatesSet = new Set();
    let offDaysSet     = new Set([0]); // Default Sunday off
    let currentYear    = new Date().getFullYear();
    let currentMonth   = new Date().getMonth(); // 0-11
    let selectedDate   = '';

    const monthNames = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December'
    ];
    const dayHeaders = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    const defaultSlotClass = 'slot-btn py-2.5 px-3 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-700 hover:border-teal-500 hover:text-teal-700 shadow-sm transition';
    const activeSlotClass  = 'slot-btn py-2.5 px-3 text-xs font-extrabold rounded-xl border-2 border-teal-600 bg-teal-600 text-white shadow-md shadow-teal-600/20 transition';
    const bookedSlotClass  = 'py-2.5 px-3 text-xs font-semibold rounded-xl border border-rose-200 bg-rose-50 text-rose-400 line-through cursor-not-allowed opacity-75';

    function formatYmd(year, month, day) {
        const m = String(month + 1).padStart(2, '0');
        const d = String(day).padStart(2, '0');
        return `${year}-${m}-${d}`;
    }

    async function loadCalendarAvailability() {
        const serviceId = serviceSelect.value;
        const dentistId = dentistSelect.value;

        selectedDate = '';
        dateInput.value = '';
        hiddenStartTime.value = '';
        submitBtn.disabled = true;

        if (!serviceId || !dentistId) {
            calendarBox.innerHTML = '<div class="text-center py-4 text-slate-500 text-xs">Select a dental procedure and dentist above to view open vs. booked dates on the calendar.</div>';
            slotsContainer.textContent = 'Select an available date on the calendar above to load time slots.';
            return;
        }

        calendarBox.innerHTML = '<div class="text-center py-4 text-slate-500 text-xs">Loading dentist calendar & booked dates...</div>';
        slotsContainer.textContent = 'Select an open date on the calendar above to view time slots.';

        try {
            const params = new URLSearchParams({
                service_id: serviceId,
                dentist_id: dentistId,
                mode: 'dates'
            });
            const res = await fetch(`${apiUrl}?${params.toString()}`, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await res.json();

            if (data.today) {
                todayStr = data.today;
            }
            bookedDatesSet = new Set(Array.isArray(data.booked_dates) ? data.booked_dates : []);
            offDaysSet     = new Set(Array.isArray(data.off_days_of_week) ? data.off_days_of_week : [0]);

            const todayParts = todayStr.split('-').map(Number);
            currentYear  = todayParts[0];
            currentMonth = todayParts[1] - 1;

            renderCalendar();
        } catch (e) {
            calendarBox.innerHTML = '<div class="text-center py-4 text-rose-600 text-xs">Could not load calendar availability.</div>';
        }
    }

    function renderCalendar() {
        calendarBox.innerHTML = '';

        // Header: Month Year + Prev/Next navigation
        const header = document.createElement('div');
        header.className = 'flex items-center justify-between mb-3 px-1';

        const todayParts = todayStr.split('-').map(Number);
        const isCurrentOrPastMonth = (currentYear < todayParts[0]) || (currentYear === todayParts[0] && currentMonth <= (todayParts[1] - 1));

        const prevBtn = document.createElement('button');
        prevBtn.type = 'button';
        prevBtn.textContent = 'Prev';
        prevBtn.disabled = isCurrentOrPastMonth;
        prevBtn.className = 'text-xs font-bold px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-35 disabled:cursor-not-allowed';
        prevBtn.addEventListener('click', () => {
            if (currentMonth === 0) {
                currentMonth = 11;
                currentYear--;
            } else {
                currentMonth--;
            }
            renderCalendar();
        });

        const title = document.createElement('div');
        title.className = 'text-sm font-extrabold text-slate-900';
        title.textContent = `${monthNames[currentMonth]} ${currentYear}`;

        const nextBtn = document.createElement('button');
        nextBtn.type = 'button';
        nextBtn.textContent = 'Next';
        nextBtn.className = 'text-xs font-bold px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-100';
        nextBtn.addEventListener('click', () => {
            if (currentMonth === 11) {
                currentMonth = 0;
                currentYear++;
            } else {
                currentMonth++;
            }
            renderCalendar();
        });

        header.appendChild(prevBtn);
        header.appendChild(title);
        header.appendChild(nextBtn);
        calendarBox.appendChild(header);

        // Weekday headers
        const dayHeaderGrid = document.createElement('div');
        dayHeaderGrid.className = 'grid grid-cols-7 gap-1.5 text-center text-[11px] font-bold uppercase text-slate-400 mb-1.5';
        dayHeaders.forEach((dh) => {
            const cell = document.createElement('div');
            cell.textContent = dh;
            dayHeaderGrid.appendChild(cell);
        });
        calendarBox.appendChild(dayHeaderGrid);

        // Days grid
        const daysGrid = document.createElement('div');
        daysGrid.className = 'grid grid-cols-7 gap-1.5';

        const firstDayOfWeek = new Date(currentYear, currentMonth, 1).getDay();
        const daysInMonth    = new Date(currentYear, currentMonth + 1, 0).getDate();

        for (let i = 0; i < firstDayOfWeek; i++) {
            const emptyCell = document.createElement('div');
            daysGrid.appendChild(emptyCell);
        }

        for (let day = 1; day <= daysInMonth; day++) {
            const ymd       = formatYmd(currentYear, currentMonth, day);
            const dayOfWeek = new Date(currentYear, currentMonth, day).getDay();
            const isPast    = ymd < todayStr;
            const isBooked  = bookedDatesSet.has(ymd);
            const isOffDay  = offDaysSet.has(dayOfWeek);
            const isActive  = (ymd === selectedDate);

            const btn = document.createElement('button');
            btn.type = 'button';

            if (isPast) {
                btn.disabled = true;
                btn.title = 'Past date (Unavailable)';
                btn.className = 'py-2 px-1 rounded-xl border border-slate-200/60 bg-slate-100 text-slate-300 text-xs font-semibold line-through cursor-not-allowed flex flex-col items-center justify-center';
                btn.innerHTML = `<span>${day}</span><span class="text-[9px] uppercase">Past</span>`;
            } else if (isBooked) {
                btn.disabled = true;
                btn.title = 'This date is already booked';
                btn.className = 'py-2 px-1 rounded-xl border border-rose-200 bg-rose-50 text-rose-600 text-xs font-bold cursor-not-allowed flex flex-col items-center justify-center';
                btn.innerHTML = `<span>${day}</span><span class="text-[9px] uppercase font-extrabold text-rose-500">Booked</span>`;
            } else if (isOffDay) {
                btn.disabled = true;
                btn.title = 'Dentist Rest Day / Closed';
                btn.className = 'py-2 px-1 rounded-xl border border-slate-200/70 bg-slate-100/70 text-slate-400 text-xs font-medium cursor-not-allowed flex flex-col items-center justify-center';
                btn.innerHTML = `<span>${day}</span><span class="text-[9px] uppercase">Off</span>`;
            } else if (isActive) {
                btn.className = 'py-2 px-1 rounded-xl border-2 border-teal-600 bg-teal-600 text-white text-xs font-extrabold shadow-md shadow-teal-600/25 flex flex-col items-center justify-center transition';
                btn.innerHTML = `<span>${day}</span><span class="text-[9px] uppercase text-teal-100">Selected</span>`;
            } else {
                btn.className = 'py-2 px-1 rounded-xl border border-slate-200 bg-white text-slate-800 hover:border-teal-500 hover:bg-teal-50/50 text-xs font-bold shadow-sm flex flex-col items-center justify-center transition';
                btn.innerHTML = `<span>${day}</span><span class="text-[9px] uppercase text-teal-600">Open</span>`;
                btn.addEventListener('click', () => {
                    selectedDate = ymd;
                    dateInput.value = ymd;
                    renderCalendar();
                    fetchAvailableSlotsForDate(ymd);
                });
            }

            daysGrid.appendChild(btn);
        }

        calendarBox.appendChild(daysGrid);
    }

    async function fetchAvailableSlotsForDate(date) {
        const serviceId = serviceSelect.value;
        const dentistId = dentistSelect.value;

        hiddenStartTime.value = '';
        submitBtn.disabled = true;

        if (!serviceId || !dentistId || !date) {
            return;
        }

        slotsContainer.textContent = 'Checking dentist schedule & real-time slot conflicts...';

        try {
            const params = new URLSearchParams({
                service_id: serviceId,
                dentist_id: dentistId,
                date: date
            });

            const response = await fetch(`${apiUrl}?${params.toString()}`, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await response.json();

            slotsContainer.innerHTML = '';

            if (!data.success || !Array.isArray(data.slots) || data.slots.length === 0) {
                slotsContainer.textContent = data.message || 'No available time slots for this dentist on the selected date.';
                return;
            }

            const openSlots = data.slots.filter((s) => !s.is_booked);
            if (openSlots.length === 0) {
                slotsContainer.textContent = 'All time slots on this date are already booked. Please choose another date.';
                bookedDatesSet.add(date);
                renderCalendar();
                return;
            }

            const grid = document.createElement('div');
            grid.className = 'grid grid-cols-2 sm:grid-cols-3 gap-2.5';

            data.slots.forEach((slot) => {
                const btn = document.createElement('button');
                btn.type = 'button';

                if (slot.is_booked) {
                    btn.disabled = true;
                    btn.textContent = `${slot.label} (Booked)`;
                    btn.className = bookedSlotClass;
                } else {
                    btn.textContent = slot.label;
                    btn.className = defaultSlotClass;
                    btn.addEventListener('click', () => {
                        document.querySelectorAll('.slot-btn').forEach((b) => {
                            b.className = defaultSlotClass;
                        });
                        btn.className = activeSlotClass;
                        hiddenStartTime.value = slot.start_time;
                        submitBtn.disabled = false;
                    });
                }

                grid.appendChild(btn);
            });

            slotsContainer.appendChild(grid);
        } catch (err) {
            slotsContainer.textContent = 'Unable to load time slots. Please try again.';
        }
    }

    serviceSelect.addEventListener('change', loadCalendarAvailability);
    dentistSelect.addEventListener('change', loadCalendarAvailability);
});
