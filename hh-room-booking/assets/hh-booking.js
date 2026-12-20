(function () {
  'use strict';

  var cfg = window.HHBookingConfig || {
    currencySymbol: '£',
    directSavings: 0.15,
    today: ''
  };

  function parseDate(str) {
    if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) {
      return null;
    }
    var parts = str.split('-').map(Number);
    return new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
  }

  function formatDateUTC(dateObj) {
    var y = dateObj.getUTCFullYear();
    var m = String(dateObj.getUTCMonth() + 1).padStart(2, '0');
    var d = String(dateObj.getUTCDate()).padStart(2, '0');
    return y + '-' + m + '-' + d;
  }

  function addDays(dateStr, days) {
    var dt = parseDate(dateStr);
    if (!dt) return '';
    dt.setUTCDate(dt.getUTCDate() + days);
    return formatDateUTC(dt);
  }

  function diffNights(checkInStr, checkOutStr) {
    var inDt = parseDate(checkInStr);
    var outDt = parseDate(checkOutStr);
    if (!inDt || !outDt) return null;
    var ms = outDt.getTime() - inDt.getTime();
    return Math.round(ms / 86400000);
  }

  function formatCurrency(amount) {
    return cfg.currencySymbol + Math.round(amount).toLocaleString('en-GB');
  }

  /* ------------------------------------------------------------------------
     1. Live Price Estimator on [hh_room_booking]
     ------------------------------------------------------------------------ */
  function initBookingForm(form) {
    var roomSelect = form.querySelector('[data-hh-room-select]');
    var checkIn = form.querySelector('[data-hh-checkin]');
    var checkOut = form.querySelector('[data-hh-checkout]');
    var guestsInput = form.querySelector('[data-hh-guests]');
    var guestsHint = form.querySelector('[data-hh-guests-hint]');
    var estimateBox = form.querySelector('[data-hh-estimate]');
    var breakdownEl = form.querySelector('[data-hh-estimate-breakdown]');
    var totalEl = form.querySelector('[data-hh-estimate-total]');
    var savingsEl = form.querySelector('[data-hh-estimate-savings]');

    if (!roomSelect || !checkIn || !checkOut || !estimateBox) {
      return;
    }

    function syncCheckoutMin() {
      if (!checkIn.value) return;
      var minOut = addDays(checkIn.value, 1);
      if (minOut) {
        checkOut.min = minOut;
        if (checkOut.value && diffNights(checkIn.value, checkOut.value) < 1) {
          checkOut.value = minOut;
        }
      }
    }

    function syncGuestLimits() {
      var opt = roomSelect.options[roomSelect.selectedIndex];
      var maxGuests = opt ? parseInt(opt.getAttribute('data-max-guests') || '4', 10) : 4;
      if (guestsInput) {
        guestsInput.max = String(maxGuests);
        if (parseInt(guestsInput.value || '1', 10) > maxGuests) {
          guestsInput.value = String(maxGuests);
        }
      }
      if (guestsHint) {
        guestsHint.textContent = 'Up to ' + maxGuests + (maxGuests === 1 ? ' guest' : ' guests');
      }
    }

    function updateEstimate() {
      syncCheckoutMin();
      syncGuestLimits();

      var opt = roomSelect.options[roomSelect.selectedIndex];
      var rate = opt ? parseFloat(opt.getAttribute('data-rate') || '0') : 0;
      var nights = diffNights(checkIn.value, checkOut.value);

      estimateBox.classList.remove('is-invalid');

      if (!rate || !roomSelect.value) {
        breakdownEl.textContent = 'Select a suite and dates to view your live direct-rate estimate.';
        totalEl.textContent = '—';
        savingsEl.textContent = 'Includes artisan breakfast · Free cancellation up to 48 hours prior';
        return;
      }

      if (nights === null || nights < 1) {
        estimateBox.classList.add('is-invalid');
        breakdownEl.textContent = 'Check-out date must be at least 1 night after check-in.';
        totalEl.textContent = '—';
        savingsEl.textContent = 'Please adjust your departure date.';
        return;
      }

      if (nights > 60) {
        estimateBox.classList.add('is-invalid');
        breakdownEl.textContent = 'Stays over 60 nights require concierge assistance.';
        totalEl.textContent = 'Call us';
        savingsEl.textContent = 'Direct concierge: +44 (0)1451 820 412';
        return;
      }

      var total = nights * rate;
      var otaTotal = total / (1 - (cfg.directSavings || 0.15));
      var saved = Math.max(0, otaTotal - total);

      breakdownEl.textContent =
        nights + (nights === 1 ? ' night' : ' nights') + ' × ' + formatCurrency(rate) + '/night';
      totalEl.textContent = formatCurrency(total);
      savingsEl.textContent =
        'Est. ' + formatCurrency(saved) + ' saved vs OTA · Artisan breakfast included';
    }

    roomSelect.addEventListener('change', updateEstimate);
    checkIn.addEventListener('change', updateEstimate);
    checkOut.addEventListener('change', updateEstimate);
    if (guestsInput) {
      guestsInput.addEventListener('change', updateEstimate);
    }

    form.addEventListener('submit', function (e) {
      var nights = diffNights(checkIn.value, checkOut.value);
      if (nights === null || nights < 1) {
        e.preventDefault();
        updateEstimate();
        checkOut.focus();
      }
    });

    form._hhUpdateEstimate = updateEstimate;
    updateEstimate();
  }

  /* ------------------------------------------------------------------------
     2. Filterable Suites Grid ([hh_rooms_grid]) + "Select Suite" Pre-fill
     ------------------------------------------------------------------------ */
  function scrollToAndHighlightForm(anchorSelector, suiteId, checkInVal, checkOutVal, guestsVal) {
    var selector = anchorSelector || '#hh-booking-form';
    var isExternalUrl = /^(https?:\/\/|\/)/i.test(selector);
    var target = !isExternalUrl
      ? (document.querySelector(selector) || document.querySelector('[data-hh-booking-form]'))
      : null;

    // Cross-page handoff (e.g. from Home or Suites & Rates -> /book/?hh_room=...#hh-booking-form)
    if (!target && isExternalUrl) {
      try {
        var url = new URL(selector, window.location.origin);
        if (suiteId) url.searchParams.set('hh_room', suiteId);
        if (checkInVal) url.searchParams.set('hh_in', checkInVal);
        if (checkOutVal) url.searchParams.set('hh_out', checkOutVal);
        if (guestsVal) url.searchParams.set('hh_guests', guestsVal);
        window.location.href = url.toString();
        return;
      } catch (err) {
        window.location.href = selector;
        return;
      }
    }

    if (!target) return;

    var form = target.matches('[data-hh-booking-form]')
      ? target
      : target.querySelector('[data-hh-booking-form]');

    if (form) {
      var select = form.querySelector('[data-hh-room-select]');
      if (select && suiteId) {
        select.value = suiteId;
      }
      if (checkInVal) {
        var inEl = form.querySelector('[data-hh-checkin]');
        if (inEl) inEl.value = checkInVal;
      }
      if (checkOutVal) {
        var outEl = form.querySelector('[data-hh-checkout]');
        if (outEl) outEl.value = checkOutVal;
      }
      if (guestsVal) {
        var gEl = form.querySelector('[data-hh-guests]');
        if (gEl) gEl.value = guestsVal;
      }
      if (typeof form._hhUpdateEstimate === 'function') {
        form._hhUpdateEstimate();
      }
    }

    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    target.classList.add('is-highlighted');
    window.setTimeout(function () {
      target.classList.remove('is-highlighted');
    }, 1800);

    var nameInput = target.querySelector('#hh_guest_name');
    if (nameInput) {
      window.setTimeout(function () {
        nameInput.focus({ preventScroll: true });
      }, 450);
    }
  }

  function initRoomsWidget(widget) {
    var chips = widget.querySelectorAll('[data-hh-filter]');
    var cards = widget.querySelectorAll('[data-hh-room-card]');
    var selectButtons = widget.querySelectorAll('[data-hh-select-suite]');
    var anchor = widget.getAttribute('data-booking-anchor') || '#hh-booking-form';

    chips.forEach(function (chip) {
      chip.addEventListener('click', function () {
        var filter = chip.getAttribute('data-hh-filter');
        chips.forEach(function (c) {
          var active = c === chip;
          c.classList.toggle('is-active', active);
          c.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        cards.forEach(function (card) {
          var loc = card.getAttribute('data-location');
          var show = filter === 'all' || loc === filter;
          card.classList.toggle('is-hidden', !show);
        });
      });
    });

    selectButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var suiteId = btn.getAttribute('data-hh-select-suite');
        scrollToAndHighlightForm(anchor, suiteId);
      });
    });
  }

  /* ------------------------------------------------------------------------
     3. Quick Booking Calculator ([hh_quick_calculator])
     ------------------------------------------------------------------------ */
  function initQuickCalculator(calc) {
    var roomSel = calc.querySelector('[data-hh-calc-room]');
    var checkIn = calc.querySelector('[data-hh-calc-checkin]');
    var checkOut = calc.querySelector('[data-hh-calc-checkout]');
    var guests = calc.querySelector('[data-hh-calc-guests]');
    var breakdownEl = calc.querySelector('[data-hh-calc-breakdown]');
    var totalEl = calc.querySelector('[data-hh-calc-total]');
    var savingsEl = calc.querySelector('[data-hh-calc-savings]');
    var continueBtn = calc.querySelector('[data-hh-calc-continue]');
    var anchor = calc.getAttribute('data-booking-anchor') || '#hh-booking-form';

    if (!roomSel || !checkIn || !checkOut) return;

    function recalc() {
      var minOut = addDays(checkIn.value, 1);
      if (minOut) {
        checkOut.min = minOut;
        if (diffNights(checkIn.value, checkOut.value) < 1) {
          checkOut.value = minOut;
        }
      }

      var opt = roomSel.options[roomSel.selectedIndex];
      var rate = opt ? parseFloat(opt.getAttribute('data-rate') || '0') : 0;
      var maxGuests = opt ? parseInt(opt.getAttribute('data-max-guests') || '4', 10) : 4;
      if (guests) {
        guests.max = String(maxGuests);
        if (parseInt(guests.value || '1', 10) > maxGuests) {
          guests.value = String(maxGuests);
        }
      }

      var nights = diffNights(checkIn.value, checkOut.value);
      if (!rate || nights === null || nights < 1) {
        breakdownEl.textContent = 'Select valid dates';
        totalEl.textContent = '—';
        return;
      }

      var total = nights * rate;
      var ota = total / (1 - (cfg.directSavings || 0.15));
      var saved = Math.max(0, ota - total);

      breakdownEl.textContent =
        nights + (nights === 1 ? ' night' : ' nights') + ' × ' + formatCurrency(rate);
      totalEl.textContent = formatCurrency(total);
      savingsEl.textContent =
        'Est. ' + formatCurrency(saved) + ' saved vs OTA · Breakfast included';
    }

    roomSel.addEventListener('change', recalc);
    checkIn.addEventListener('change', recalc);
    checkOut.addEventListener('change', recalc);

    if (continueBtn) {
      continueBtn.addEventListener('click', function () {
        scrollToAndHighlightForm(
          anchor,
          roomSel.value,
          checkIn.value,
          checkOut.value,
          guests ? guests.value : ''
        );
      });
    }

    recalc();
  }

  /* ------------------------------------------------------------------------
     4. Accessible FAQ Accordion ([hh_faq])
     ------------------------------------------------------------------------ */
  function initFaq(faqEl) {
    var triggers = faqEl.querySelectorAll('[data-hh-faq-trigger]');
    triggers.forEach(function (trigger) {
      trigger.addEventListener('click', function () {
        var item = trigger.closest('.hh-faq__item');
        var panelId = trigger.getAttribute('aria-controls');
        var panel = panelId ? document.getElementById(panelId) : null;
        var expanded = trigger.getAttribute('aria-expanded') === 'true';

        trigger.setAttribute('aria-expanded', expanded ? 'false' : 'true');
        if (item) {
          item.classList.toggle('is-open', !expanded);
        }
        if (panel) {
          panel.hidden = expanded;
        }
      });
    });
  }

  /* ------------------------------------------------------------------------
     5. Facilities Hover-Preview Mega-Menu ([hh_nav_menu])
     ------------------------------------------------------------------------ */
  function initFacilitiesMegaMenu(mega) {
    var trigger = mega.querySelector('[data-hh-mega-trigger]');
    var items = mega.querySelectorAll('[data-hh-facility-item]');
    var previewImg = mega.querySelector('[data-hh-preview-img]');
    var previewTitle = mega.querySelector('[data-hh-preview-title]');
    var previewSub = mega.querySelector('[data-hh-preview-sub]');
    var previewBadge = mega.querySelector('[data-hh-preview-badge]');
    var preloaded = false;

    function preloadImages() {
      if (preloaded) return;
      preloaded = true;
      items.forEach(function (item) {
        var src = item.getAttribute('data-image');
        if (src) {
          var img = new Image();
          img.src = src;
        }
      });
    }

    function activateItem(item) {
      items.forEach(function (el) {
        el.classList.toggle('is-active', el === item);
      });

      var imgSrc = item.getAttribute('data-image');
      var title = item.getAttribute('data-title') || '';
      var sub = item.getAttribute('data-subtitle') || '';
      var badge = item.getAttribute('data-badge') || '';

      if (previewImg && imgSrc && previewImg.getAttribute('src') !== imgSrc) {
        previewImg.style.opacity = '0.35';
        previewImg.src = imgSrc;
        previewImg.alt = title;
        previewImg.onload = function () {
          previewImg.style.opacity = '1';
        };
      }
      if (previewTitle) previewTitle.textContent = title;
      if (previewSub) previewSub.textContent = sub;
      if (previewBadge) previewBadge.textContent = badge;
    }

    mega.addEventListener('mouseenter', preloadImages);

    items.forEach(function (item) {
      item.addEventListener('mouseenter', function () {
        activateItem(item);
      });
      item.addEventListener('focus', function () {
        activateItem(item);
      });
      item.addEventListener('click', function () {
        mega.classList.remove('is-open');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      });
    });

    if (trigger) {
      trigger.addEventListener('click', function (e) {
        var href = trigger.getAttribute('href') || '';
        var isRealPageLink = href && href.charAt(0) !== '#';
        if (isRealPageLink && window.innerWidth > 780) {
          return;
        }
        e.preventDefault();
        preloadImages();
        var open = mega.classList.toggle('is-open');
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }

    document.addEventListener('click', function (e) {
      if (!mega.contains(e.target)) {
        mega.classList.remove('is-open');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && mega.classList.contains('is-open')) {
        mega.classList.remove('is-open');
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-hh-booking-form]').forEach(initBookingForm);
    document.querySelectorAll('[data-hh-rooms-widget]').forEach(initRoomsWidget);
    document.querySelectorAll('[data-hh-quick-calc]').forEach(initQuickCalculator);
    document.querySelectorAll('[data-hh-faq]').forEach(initFaq);
    document.querySelectorAll('[data-hh-mega]').forEach(initFacilitiesMegaMenu);
  });
})();
