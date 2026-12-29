'use strict';
/*
 * Rental Quote Desk — dependency-free frontend mirror of
 * src/services/RentalQuoteDesk.php quote(). Builds a hire quote ENQUIRY
 * only: no payment is taken, no availability or stock is reserved, no
 * visitor data is stored and no external requests are made. The business
 * confirms availability and the refundable deposit itself.
 */
(function () {
  var FULFILMENT = ['collect', 'delivery'];
  var MAX_NAME_LENGTH = 80;
  var MAX_LINES = 50;

  function isNum(v) {
    return (typeof v === 'number' || (typeof v === 'string' && v.trim() !== ''))
      && isFinite(Number(v));
  }
  function isMoney(v) { return isNum(v) && Math.abs(Number(v)) <= 100000; }
  function isIntIn(v, min, max) {
    return isNum(v) && Math.floor(Number(v)) === Number(v) && Number(v) >= min && Number(v) <= max;
  }
  function isEmail(v) {
    return typeof v === 'string' && v.length <= 254 && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
  }
  function cleanText(v) {
    if (typeof v === 'string') return v.trim();
    if (typeof v === 'number' && isFinite(v)) return String(v).trim();
    return null;
  }
  function round2(v) { return Math.round((v + Number.EPSILON) * 100) / 100; }
  function strLen(v) { return Array.from(v).length; }

  function formatMoney(symbol, amount) {
    var rounded = round2(amount);
    var sign = rounded < 0 ? '-' : '';
    var parts = Math.abs(rounded).toFixed(2).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return sign + symbol + parts.join('.');
  }

  function daysInMonth(year, month) {
    if (month === 2) {
      var leap = (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0;
      return leap ? 29 : 28;
    }
    return [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][month - 1];
  }

  function isValidDate(date) {
    if (typeof date !== 'string') return false;
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
    if (!m) return false;
    var month = Number(m[2]);
    var day = Number(m[3]);
    return month >= 1 && month <= 12 && day >= 1 && day <= daysInMonth(Number(m[1]), month);
  }

  function addDays(date, days) {
    var parts = date.split('-').map(Number);
    var dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + days));
    function pad(n) { return String(n).padStart(2, '0'); }
    return dt.getUTCFullYear() + '-' + pad(dt.getUTCMonth() + 1) + '-' + pad(dt.getUTCDate());
  }

  function daysLabel(days) { return days + ' day' + (days === 1 ? '' : 's'); }
  function weeksLabel(weeks) { return weeks + ' week' + (weeks === 1 ? '' : 's'); }

  function reference(parts, startDate) {
    // Money values are passed pre-formatted by quote() so both sides hash
    // identical strings (PHP formats floats with 2dp).
    var canonical = parts.map(function (part) { return String(part); }).join('|');
    var hash = 2166136261;
    // FNV-1a over UTF-8 bytes to match PHP ord() on the raw string.
    var bytes = new TextEncoder().encode(canonical);
    for (var i = 0; i < bytes.length; i++) {
      hash ^= bytes[i];
      hash = Math.imul(hash, 16777619);
    }
    var hex = (hash >>> 0).toString(16).padStart(8, '0');
    return 'RQ-' + startDate.replace(/-/g, '') + '-' + hex.slice(0, 4).toUpperCase();
  }

  function validateConfig(config) {
    var errors = [];
    config = config && typeof config === 'object' ? config : {};

    var businessName = config.businessName;
    if (typeof businessName !== 'string' || businessName.trim() === '' || strLen(businessName) > 120) {
      errors.push('Business name is required (max 120 characters).');
    }
    var symbol = config.currencySymbol;
    if (typeof symbol !== 'string' || symbol.trim() === '' || strLen(symbol) > 5) {
      errors.push('Currency symbol is required (max 5 characters).');
    }
    if (typeof config.currencyCode !== 'string' || !/^[A-Za-z]{3}$/.test(config.currencyCode)) {
      errors.push('Currency code must be a 3-letter ISO code.');
    }
    var whatsapp = config.whatsappNumber == null ? '' : config.whatsappNumber;
    if (typeof whatsapp !== 'string') {
      errors.push('WhatsApp number must be a string.');
    } else if (whatsapp.trim() !== '') {
      var digits = whatsapp.replace(/\D+/g, '');
      if (!/^\+?[\d\s\-()]+$/.test(whatsapp.trim()) || digits.length < 7 || digits.length > 15) {
        errors.push('WhatsApp number must contain 7 to 15 digits.');
      }
    }
    var email = config.contactEmail == null ? '' : config.contactEmail;
    if (typeof email !== 'string' || (email.trim() !== '' && !isEmail(email.trim()))) {
      errors.push('Contact email must be a valid email address.');
    }
    if (!isIntIn(config.leadTimeDays, 0, 365)) {
      errors.push('Lead time days must be a whole number from 0 to 365.');
    }
    if (!isIntIn(config.minDays, 1, 365)) {
      errors.push('Minimum hire days must be a whole number from 1 to 365.');
    }
    if (!isIntIn(config.maxDays, 1, 365)) {
      errors.push('Maximum hire days must be a whole number from 1 to 365.');
    } else if (isIntIn(config.minDays, 1, 365) && Number(config.maxDays) < Number(config.minDays)) {
      errors.push('Maximum hire days must be at least the minimum hire days.');
    }
    if (typeof config.deliveryEnabled !== 'boolean') {
      errors.push('Delivery enabled must be true or false.');
    }
    if (!isMoney(config.deliveryFee) || Number(config.deliveryFee) < 0) {
      errors.push('Delivery fee must be zero or more.');
    }
    if (!isMoney(config.freeDeliveryThreshold) || Number(config.freeDeliveryThreshold) < 0) {
      errors.push('Free delivery threshold must be zero or more (0 means delivery is never free).');
    }
    var blackout = config.blackoutDates == null ? [] : config.blackoutDates;
    if (!Array.isArray(blackout) || blackout.length > 366) {
      errors.push('Blackout dates must be a list of at most 366 dates.');
    } else {
      var seenDates = {};
      for (var b = 0; b < blackout.length; b++) {
        if (!isValidDate(blackout[b])) {
          errors.push('Blackout dates must be valid dates (YYYY-MM-DD).');
          break;
        }
        if (seenDates[blackout[b]]) {
          errors.push('Blackout dates must not repeat.');
          break;
        }
        seenDates[blackout[b]] = true;
      }
    }
    var terms = config.termsText == null ? '' : config.termsText;
    if (typeof terms !== 'string' || strLen(terms) > 2000) {
      errors.push('Terms text must be a string of at most 2000 characters.');
    }

    var items = config.items;
    if (!Array.isArray(items) || items.length === 0 || items.length > 100) {
      errors.push('At least one hire item is required (max 100).');
    } else {
      var seenIds = {};
      items.forEach(function (item, i) {
        var label = 'Item ' + (i + 1);
        if (!item || typeof item !== 'object' || Array.isArray(item)) {
          errors.push(label + ' must be an object.');
          return;
        }
        if (typeof item.id !== 'string' || !/^[a-z0-9][a-z0-9\-_]*$/.test(item.id)) {
          errors.push(label + ' id must use lowercase letters, numbers, hyphens or underscores.');
        } else if (seenIds[item.id]) {
          errors.push(label + " id '" + item.id + "' is used more than once.");
        } else {
          seenIds[item.id] = true;
        }
        if (typeof item.name !== 'string' || item.name.trim() === '' || strLen(item.name) > 100) {
          errors.push(label + ' name is required (max 100 characters).');
        }
        var description = item.description == null ? '' : item.description;
        if (typeof description !== 'string' || strLen(description) > 300) {
          errors.push(label + ' description must be at most 300 characters.');
        }
        var category = item.category == null ? '' : item.category;
        if (typeof category !== 'string' || strLen(category) > 60) {
          errors.push(label + ' category must be at most 60 characters.');
        }
        if (!isMoney(item.dailyRate) || Number(item.dailyRate) <= 0) {
          errors.push(label + ' dailyRate must be greater than zero.');
        }
        if (item.weeklyRate != null && (!isMoney(item.weeklyRate) || Number(item.weeklyRate) <= 0)) {
          errors.push(label + ' weeklyRate must be greater than zero, or null for no weekly rate.');
        }
        var deposit = item.depositPerUnit == null ? 0 : item.depositPerUnit;
        if (!isMoney(deposit) || Number(deposit) < 0) {
          errors.push(label + ' depositPerUnit must be zero or more.');
        }
        if (!isIntIn(item.stock, 1, 10000)) {
          errors.push(label + ' stock must be a whole number from 1 to 10000.');
        }
      });
    }
    return errors;
  }

  function unitHire(dailyRate, weeklyRate, days) {
    var daily = round2(dailyRate);
    if (weeklyRate == null) {
      return { charge: round2(days * daily), basis: daysLabel(days) };
    }
    var weekly = round2(weeklyRate);
    var wholeWeeks = Math.floor(days / 7);
    var remainder = days % 7;
    // Tie preference: whole weeks, then weeks+days, then all-daily.
    var best = round2(Math.ceil(days / 7) * weekly);
    var basis = weeksLabel(Math.ceil(days / 7));
    var mixed = round2(wholeWeeks * weekly + remainder * daily);
    if (mixed < best) {
      best = mixed;
      basis = wholeWeeks > 0
        ? weeksLabel(wholeWeeks) + (remainder > 0 ? ' + ' + daysLabel(remainder) : '')
        : daysLabel(days);
    }
    var allDaily = round2(days * daily);
    if (allDaily < best) {
      best = allDaily;
      basis = daysLabel(days);
    }
    return { charge: best, basis: basis };
  }

  function parseWhole(value) {
    if (typeof value === 'boolean' || value == null || value === '' || !isNum(value)) return null;
    var num = Number(value);
    if (!isFinite(num) || num !== Math.floor(num) || Math.abs(num) > 1000000) return null;
    return num;
  }

  function quote(config, input, today) {
    function fail(errors) {
      return {
        ok: false, errors: errors, reference: null, lines: [],
        hireSubtotal: null, deliveryFee: null, depositTotal: null,
        amountDue: null, totalWithDeposit: null, startDate: null,
        endDate: null, returnDate: null, days: null, fulfilment: null,
        enquiryText: null, whatsappUrl: null, mailtoUrl: null
      };
    }
    config = config && typeof config === 'object' ? config : {};
    input = input && typeof input === 'object' ? input : {};

    var configErrors = validateConfig(config);
    if (configErrors.length) return fail(configErrors);

    if (today == null) {
      var now = new Date();
      today = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0')
        + '-' + String(now.getDate()).padStart(2, '0');
    }
    if (!isValidDate(today)) return fail(['Invalid reference date.']);

    var errors = [];
    var itemsById = {};
    config.items.forEach(function (item) { itemsById[item.id] = item; });

    // Lines (duplicate item lines are merged).
    var merged = {};
    var mergedOrder = [];
    var rawLines = input.lines;
    if (!Array.isArray(rawLines) || rawLines.length === 0) {
      errors.push('Please choose at least one item to hire.');
    } else if (rawLines.length > MAX_LINES) {
      errors.push('Too many lines (max ' + MAX_LINES + ').');
    } else {
      rawLines.forEach(function (line) {
        if (!line || typeof line !== 'object' || Array.isArray(line)) {
          errors.push('Each line must choose an item and a quantity.');
          return;
        }
        if (typeof line.itemId !== 'string' || !itemsById[line.itemId]) {
          errors.push('One of the chosen items is not available.');
          return;
        }
        var quantity = parseWhole(line.quantity);
        if (quantity === null || quantity < 1) {
          errors.push('Quantity for ' + itemsById[line.itemId].name.trim()
            + ' must be a whole number of at least 1.');
          return;
        }
        if (merged[line.itemId] == null) mergedOrder.push(line.itemId);
        merged[line.itemId] = (merged[line.itemId] || 0) + quantity;
      });
      mergedOrder.forEach(function (itemId) {
        var stock = Number(itemsById[itemId].stock);
        if (merged[itemId] > stock) {
          errors.push('Only ' + stock + ' × ' + itemsById[itemId].name.trim()
            + ' available to hire.');
        }
      });
    }

    var startDate = input.startDate;
    if (!isValidDate(startDate)) {
      errors.push('Start date must be a valid date (YYYY-MM-DD).');
      startDate = null;
    } else if (startDate < today) {
      errors.push('Start date cannot be in the past.');
    } else if (startDate < addDays(today, Number(config.leadTimeDays))) {
      errors.push('We need at least ' + Number(config.leadTimeDays)
        + ' day' + (Number(config.leadTimeDays) === 1 ? '' : 's')
        + ' notice — earliest start is ' + addDays(today, Number(config.leadTimeDays)) + '.');
    }

    var days = parseWhole(input.days);
    if (days === null) {
      errors.push('Hire length must be a whole number of days.');
    } else if (days < Number(config.minDays) || days > Number(config.maxDays)) {
      errors.push('Hire length must be between ' + Number(config.minDays)
        + ' and ' + Number(config.maxDays) + ' days.');
    }

    if (startDate !== null && days !== null && days >= 1 && days <= 366
        && Array.isArray(config.blackoutDates) && config.blackoutDates.length) {
      var blackout = {};
      config.blackoutDates.forEach(function (date) { blackout[date] = true; });
      for (var offset = 0; offset < days; offset++) {
        var date = addDays(startDate, offset);
        if (blackout[date]) {
          errors.push('We are closed on ' + date + ' — please choose dates that avoid it.');
          break;
        }
      }
    }

    var fulfilment = input.fulfilment;
    if (FULFILMENT.indexOf(fulfilment) === -1) {
      errors.push('Please choose collection or delivery.');
      fulfilment = null;
    } else if (fulfilment === 'delivery' && config.deliveryEnabled !== true) {
      errors.push('Delivery is not available — collection only.');
    }

    var customerName = cleanText(input.customerName == null ? '' : input.customerName);
    if (customerName === null) {
      errors.push('Your name must be text.');
      customerName = '';
    } else if (strLen(customerName) > MAX_NAME_LENGTH) {
      errors.push('Your name must be at most ' + MAX_NAME_LENGTH + ' characters.');
    }

    if (errors.length) return fail(errors);

    var lines = [];
    var hireSubtotal = 0;
    var depositTotal = 0;
    mergedOrder.forEach(function (itemId) {
      var item = itemsById[itemId];
      var quantity = merged[itemId];
      var daily = round2(Number(item.dailyRate));
      var weekly = item.weeklyRate == null ? null : round2(Number(item.weeklyRate));
      var depositPerUnit = round2(Number(item.depositPerUnit == null ? 0 : item.depositPerUnit));
      var unit = unitHire(daily, weekly, days);
      var hireCharge = round2(unit.charge * quantity);
      var deposit = round2(depositPerUnit * quantity);
      hireSubtotal = round2(hireSubtotal + hireCharge);
      depositTotal = round2(depositTotal + deposit);
      lines.push({
        itemId: itemId,
        name: item.name.trim(),
        category: (item.category || '').trim(),
        quantity: quantity,
        dailyRate: daily,
        weeklyRate: weekly,
        depositPerUnit: depositPerUnit,
        unitHire: unit.charge,
        rateBasis: unit.basis,
        hireCharge: hireCharge,
        deposit: deposit
      });
    });

    var deliveryFee = 0;
    if (fulfilment === 'delivery') {
      var threshold = round2(Number(config.freeDeliveryThreshold));
      deliveryFee = (threshold > 0 && hireSubtotal >= threshold)
        ? 0 : round2(Number(config.deliveryFee));
    }
    var amountDue = round2(hireSubtotal + deliveryFee);
    var totalWithDeposit = round2(amountDue + depositTotal);
    var endDate = addDays(startDate, days - 1);
    var returnDate = addDays(startDate, days);

    var canonicalLines = lines.map(function (line) {
      return line.itemId + ':' + line.quantity;
    }).sort();
    var ref = reference([
      canonicalLines.join(','), startDate, days, fulfilment, customerName,
      hireSubtotal.toFixed(2), depositTotal.toFixed(2), amountDue.toFixed(2)
    ], startDate);

    var symbol = config.currencySymbol;
    var text = ['Hire quote enquiry ' + ref + ' — ' + config.businessName.trim()];
    if (customerName !== '') text.push('Name: ' + customerName);
    text.push('Hire from ' + startDate + ' to ' + endDate + ' (' + daysLabel(days)
      + '), return on ' + returnDate + '.');
    lines.forEach(function (line) {
      text.push(line.quantity + ' × ' + line.name + ' (' + line.rateBasis
        + ' at ' + formatMoney(symbol, line.unitHire) + ' each): '
        + formatMoney(symbol, line.hireCharge)
        + (line.deposit > 0
          ? ' + ' + formatMoney(symbol, line.deposit) + ' refundable deposit' : ''));
    });
    text.push('Hire subtotal: ' + formatMoney(symbol, hireSubtotal));
    text.push(fulfilment === 'delivery'
      ? 'Delivery: ' + (deliveryFee > 0 ? formatMoney(symbol, deliveryFee) : 'Free')
      : 'Collection: no delivery fee');
    text.push('Amount due for hire: ' + formatMoney(symbol, amountDue));
    text.push('Refundable deposit (separate, returned on safe return): '
      + formatMoney(symbol, depositTotal));
    text.push('Total including deposit: ' + formatMoney(symbol, totalWithDeposit));
    text.push('This is an enquiry only — no payment has been taken and nothing is '
      + 'reserved yet. ' + config.businessName.trim()
      + ' will confirm availability and the deposit.');
    var enquiryText = text.join('\n');

    var whatsappUrl = null;
    var digits = String(config.whatsappNumber || '').replace(/\D+/g, '');
    if (digits !== '') {
      whatsappUrl = 'https://wa.me/' + digits + '?text=' + encodeURIComponent(enquiryText);
    }
    var mailtoUrl = null;
    var contactEmail = String(config.contactEmail || '').trim();
    if (contactEmail !== '') {
      mailtoUrl = 'mailto:' + contactEmail
        + '?subject=' + encodeURIComponent('Hire quote enquiry ' + ref)
        + '&body=' + encodeURIComponent(enquiryText);
    }

    return {
      ok: true, errors: [], reference: ref, lines: lines,
      hireSubtotal: hireSubtotal, deliveryFee: deliveryFee,
      depositTotal: depositTotal, amountDue: amountDue,
      totalWithDeposit: totalWithDeposit, startDate: startDate,
      endDate: endDate, returnDate: returnDate, days: days,
      fulfilment: fulfilment, enquiryText: enquiryText,
      whatsappUrl: whatsappUrl, mailtoUrl: mailtoUrl
    };
  }

  var api = {
    quote: quote,
    validateConfig: validateConfig,
    unitHire: unitHire,
    formatMoney: formatMoney,
    isValidDate: isValidDate,
    addDays: addDays,
    reference: reference
  };
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
  }

  /* ---- Browser widget wiring (textContent only: user text is never HTML) ---- */
  if (typeof document === 'undefined') return;

  function initWidget(root) {
    var config;
    try { config = JSON.parse(root.getAttribute('data-rqd-config') || '{}'); }
    catch (e) { return; }
    var form = root.querySelector('[data-rqd-form]');
    if (!form) return;
    var qtyInputs = Array.prototype.slice.call(form.querySelectorAll('[data-rqd-qty]'));
    var startField = form.querySelector('[name="startDate"]');
    var daysField = form.querySelector('[name="days"]');
    var nameField = form.querySelector('[name="customerName"]');
    var errorsBox = root.querySelector('[data-rqd-errors]');
    var summary = root.querySelector('[data-rqd-summary]');
    var whatsappBtn = root.querySelector('[data-rqd-whatsapp]');
    var emailBtn = root.querySelector('[data-rqd-email]');
    var printBtn = root.querySelector('[data-rqd-print]');

    // Quantity steppers adjust their input, then the form updates.
    Array.prototype.forEach.call(form.querySelectorAll('[data-rqd-step]'), function (button) {
      button.addEventListener('click', function () {
        var target = form.querySelector('[data-rqd-qty="' + button.getAttribute('data-rqd-target') + '"]');
        if (!target) return;
        var step = Number(button.getAttribute('data-rqd-step')) || 0;
        var max = Number(target.getAttribute('max')) || 0;
        var next = (Number(target.value) || 0) + step;
        target.value = String(Math.max(0, max > 0 ? Math.min(max, next) : next));
        update();
      });
    });

    function setText(el, text) { if (el) el.textContent = text; }
    function setButton(el, url) {
      if (!el) return;
      if (url) { el.setAttribute('href', url); el.removeAttribute('aria-disabled'); el.classList.remove('rqd-disabled'); }
      else { el.removeAttribute('href'); el.setAttribute('aria-disabled', 'true'); el.classList.add('rqd-disabled'); }
    }

    function update() {
      var lines = [];
      qtyInputs.forEach(function (input) {
        var quantity = Number(input.value) || 0;
        if (quantity > 0) {
          lines.push({ itemId: input.getAttribute('data-rqd-qty'), quantity: quantity });
        }
      });
      var fulfilmentField = form.querySelector('[name="fulfilment"]:checked');
      var result = quote(config, {
        lines: lines,
        startDate: startField ? startField.value : '',
        days: daysField ? Number(daysField.value) : null,
        fulfilment: fulfilmentField ? fulfilmentField.value : 'collect',
        customerName: nameField ? nameField.value : ''
      });

      if (result.ok) {
        var symbol = config.currencySymbol;
        var summaryLines = result.lines.map(function (line) {
          return line.quantity + ' × ' + line.name + ' (' + line.rateBasis + '): '
            + formatMoney(symbol, line.hireCharge);
        });
        summaryLines.push('Hire subtotal: ' + formatMoney(symbol, result.hireSubtotal));
        summaryLines.push(result.fulfilment === 'delivery'
          ? 'Delivery: ' + (result.deliveryFee > 0 ? formatMoney(symbol, result.deliveryFee) : 'Free')
          : 'Collection: no delivery fee');
        summaryLines.push('Refundable deposit (separate): ' + formatMoney(symbol, result.depositTotal));
        summaryLines.push('Amount due for hire: ' + formatMoney(symbol, result.amountDue));
        summaryLines.push('Total including deposit: ' + formatMoney(symbol, result.totalWithDeposit));
        summaryLines.push('Hire ' + result.startDate + ' to ' + result.endDate
          + ' · return ' + result.returnDate + ' · Ref ' + result.reference);
        setText(summary, summaryLines.join('\n'));
        setText(errorsBox, '');
      } else {
        setText(summary, '');
        // Before anything is chosen, prompt instead of listing every error.
        setText(errorsBox, lines.length === 0
          ? 'Choose quantities above to see your quote.'
          : result.errors.join('\n'));
      }
      setButton(whatsappBtn, result.ok ? result.whatsappUrl : null);
      setButton(emailBtn, result.ok ? result.mailtoUrl : null);
      if (printBtn) printBtn.disabled = !result.ok;
    }

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', function (event) { event.preventDefault(); });
    if (printBtn) printBtn.addEventListener('click', function () { window.print(); });
    update();
  }

  function initAll() {
    document.querySelectorAll('[data-rqd-root]').forEach(initWidget);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
