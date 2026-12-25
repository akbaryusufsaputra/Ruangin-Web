import _ from 'lodash';

export function formatMoney(number, decimals, dec_point, thousands_sep) {
    decimals = typeof decimals !== "undefined" ? decimals : 0;
    dec_point = typeof dec_point !== "undefined" ? dec_point : ",";
    thousands_sep = typeof thousands_sep !== "undefined" ? thousands_sep : ".";

    var n = !isFinite(+number) ? NaN : +number,
        prec = !isFinite(+decimals) ? NaN : Math.abs(decimals),
        sep = thousands_sep,
        dec = dec_point,
        toFixedFix = function(n, prec) {
            // Fix for IE parseFloat(0.55).toFixed(0) = 0;
            var k = Math.pow(10, prec);
            return Math.round(n * k) / k;
        },
        s = (prec ? toFixedFix(n, prec) : Math.round(n)).toString().split(".");
    if (s[0].length > 3) {
        s[0] = s[0].replace(/\B(?=(?:\d{3})+(?!\d))/g, sep);
    }
    if ((s[1] || "").length < prec) {
        s[1] = s[1] || "";
        s[1] += new Array(prec - s[1].length + 1).join("0");
    }

    return s.join(dec);
}

export function hasAccess(access, userAccess) {
    access = typeof access !== "undefined" ? access : "";
    userAccess = typeof userAccess !== "undefined" ? userAccess : [];

    if (_.isArray(access)) {
        let allowed = 0;
        _.forEach(access, (menuAccess) => {
            if (_.includes(userAccess, menuAccess)) {
                allowed = allowed + 1;
            }
        });
        return allowed > 0;
    }
    return access === true ? true : _.includes(userAccess, access);
}

import i18n from "@/i18n.json";

export function lang(locale, fileName, keyName, params) {
    params = typeof params !== "undefined" ? params : null;

    _.templateSettings.interpolate = /:([\w\d]*)/g;
    let compiled = _.template(i18n[locale][fileName][keyName]);
    return compiled(params);
}

export function formatDate(date) {
    // dateformat : dd MM yyyy
    var bln = [
        "Januari",
        "Februari",
        "Maret",
        "April",
        "Mei",
        "Juni",
        "Juli",
        "Agustus",
        "September",
        "Oktober",
        "November",
        "Desember",
    ];
    var d = new Date(date || Date.now()),
        month = bln[d.getMonth()],
        day = "" + d.getDate(),
        year = d.getFullYear();

    // if (day.length < 2) day = '0' + day;

    return [day, month, year].join(" ");
}

/* A datetime-local input speaks the time of this computer, the server keeps UTC. */
export function toLocalInput(value) {
    if (!value) return "";
    const date = new Date(value);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

export function fromLocalInput(value) {
    return value ? new Date(value).toISOString() : null;
}

export function formatDateTime(value, showTime = false) {
    if (!value) return "-";
    const date = new Date(value);

    // Validasi tanggal
    if (isNaN(date.getTime())) return "Invalid Date";

    const datePart = new Intl.DateTimeFormat("en-GB", {
        day: "2-digit",
        month: "long",
        year: "numeric",
    }).format(date);

    // 2. Format Bagian Waktu (15:30)
    const timePart = new Intl.DateTimeFormat("en-GB", {
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hour12: false,
    }).format(date);

    return `${datePart} - ${timePart}`;
}

/*
 * An EventSummary's dates — "12–14 October 2026", collapsed to one date when
 * the event is a day. Shared by the organiser's and the faculty dashboard.
 */
export function eventDateRange(event) {
    if (!event?.starts_at) return "Schedule not set";

    const start = new Date(event.starts_at);
    const end = new Date(event.ends_at ?? event.starts_at);
    const long = { day: "numeric", month: "long", year: "numeric" };

    if (start.getTime() === end.getTime()) {
        return start.toLocaleDateString("en-GB", long);
    }

    const sameMonth =
        start.getMonth() === end.getMonth() &&
        start.getFullYear() === end.getFullYear();

    return sameMonth
        ? `${start.getDate()}–${end.toLocaleDateString("en-GB", long)}`
        : `${start.toLocaleDateString("en-GB", long)} – ${end.toLocaleDateString("en-GB", long)}`;
}

export default {
    methods: {
        formatMoney,
        hasAccess,
        lang,
        formatDate,
        formatDateTime,
    },
};