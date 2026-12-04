/*
 * Client-side validation for the two public registration forms.
 *
 * The dividing line, and it is deliberate: the browser answers everything that
 * can be decided from what is on the screen — required, shape, length, the two
 * passwords matching — and the server answers everything that needs the
 * database, the config or the audience (username and email uniqueness, that a
 * participant category belongs to the audience the visitor chose, the OTP
 * quota). The server also re-checks every rule below. This layer is a faster
 * first answer, never the authority: a crafted payload skips it entirely.
 *
 * Each helper returns a message or null, so rules compose with ?? and the
 * first failing one wins.
 */

import { reactive } from "vue";

export function required(value, message = "This field is required.") {
  const empty =
    value === null ||
    value === undefined ||
    (typeof value === "string" && value.trim() === "");

  return empty ? message : null;
}

export function maxLen(value, max, message = null) {
  if (!value) {
    return null;
  }

  return String(value).length > max
    ? (message ?? `Must not exceed ${max} characters.`)
    : null;
}

export function minLen(value, min, message = null) {
  if (!value) {
    return null;
  }

  return String(value).length < min
    ? (message ?? `Must be at least ${min} characters.`)
    : null;
}

/*
 * The password rule for users.password, as a checklist.
 *
 * Client twin of password_rules() in app/Helpers/collections.php — the two
 * have to move together. It exists because the rule used to live in three
 * places and drifted: the profile screen showed "one uppercase letter" and
 * "one number" that nothing enforced, while both registration forms capped
 * the length at 16 and the profile did not. One list, drawn by
 * Components/Input/PasswordRules.vue and checked by passwordStrength() below.
 */
export function passwordRules(value) {
  const password = String(value ?? "");

  return [
    { label: "At least 8 characters", met: password.length >= 8 },
    { label: "One uppercase letter", met: /[A-Z]/.test(password) },
    { label: "One number", met: /\d/.test(password) },
  ];
}

export function passwordStrength(
  value,
  message = "Password must be at least 8 characters, with one uppercase letter and one number.",
) {
  if (!value) {
    return null;
  }

  return passwordRules(value).every((rule) => rule.met) ? null : message;
}

export function alphaDash(value, message = null) {
  if (!value) {
    return null;
  }

  /* Laravel's alpha_dash: letters, digits, dashes, underscores. */
  return /^[A-Za-z0-9_-]+$/.test(value)
    ? null
    : (message ?? "May only contain letters, numbers, dashes and underscores.");
}

export function digits(value, max, message = null) {
  if (!value) {
    return null;
  }

  if (!/^\d+$/.test(value)) {
    return message ?? "Digits only.";
  }

  return value.length > max ? (message ?? `At most ${max} digits.`) : null;
}

/*
 * A fixed-width number, such as an Indonesian NIK: exactly this many digits,
 * no more and no less. digits() above answers "at most", which is a different
 * question and the reason a nine-digit NIK used to pass.
 */
export function exactDigits(value, length, message = null) {
  if (!value) {
    return null;
  }

  return /^\d+$/.test(value) && value.length === length
    ? null
    : (message ?? `Must be exactly ${length} digits.`);
}

/*
 * The identity number on the two sponsor forms — Buy Sponsor Package and Edit
 * participant details — which must accept exactly what each other accepts.
 *
 * An Indonesian category asks for a NIK, exactly 16 digits. An overseas one
 * asks for a passport number, which may well carry letters, so it is only held
 * to the server's ceiling of 20 — never filtered by character.
 * Twin of RegistrationFormSetting::validationRules() narrowed by
 * ParticipantRegistrationController::applyOverseasNikRule().
 */
export const NIK_LENGTH = 16;
export const PASSPORT_MAX_LENGTH = 20;

/* What may stand in the field at all: letters and symbols cannot be typed
   into a NIK, and neither can a 17th digit. maxlength alone would still let a
   paste bring separators through. */
export function cleanIdentityNumber(value, isOverseas) {
  const text = String(value ?? "");

  return isOverseas
    ? text.slice(0, PASSPORT_MAX_LENGTH)
    : text.replace(/\D/g, "").slice(0, NIK_LENGTH);
}

export function identityNumberError(value, isOverseas) {
  return isOverseas
    ? maxLen(value, PASSPORT_MAX_LENGTH, `Passport number must not exceed ${PASSPORT_MAX_LENGTH} characters.`)
    : exactDigits(value, NIK_LENGTH, `NIK must be exactly ${NIK_LENGTH} digits.`);
}

/*
 * Deliberately loose. The browser cannot know whether an address exists, and a
 * strict pattern rejects valid addresses far more often than it catches a real
 * mistake. The server's `email` rule and the OTP itself are the real checks.
 */
export function emailish(
  value,
  message = "The email address format is invalid.",
) {
  if (!value) {
    return null;
  }

  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ? null : message;
}

export function matches(value, other, message) {
  if (!value) {
    return null;
  }

  return value === other ? null : message;
}

/*
 * A name only — letters, spaces, hyphens, apostrophes.
 *
 * Twin of the `name` regex in ParticipantRegistrationController::
 * structuralRules(); the two have to move together. Dots and commas are
 * refused outright rather than matched against a list of known titles,
 * because the title is added for display by ParticipantCategory::applyTitle()
 * and a title typed in here is printed twice on the badge.
 */
const NAME_PATTERN = /^\p{L}[\p{L}\s'-]*$/u;

export function nameWithoutTitle(
  value,
  message = 'Enter your name only — no titles, degrees, dots or commas. Write "John Doe", not "dr. John Doe, Sp.PD".',
) {
  if (!value) {
    return null;
  }

  return NAME_PATTERN.test(value.trim()) ? null : message;
}

/*
 * Both bounds are ISO strings (Y-m-d), compared as strings on purpose: the
 * values come from flatpickr in that format, and a string compare has no
 * timezone to get wrong.
 */
export function dateBetween(value, min, max, messages = {}) {
  if (!value) {
    return null;
  }

  if (min && value < min) {
    return messages.min ?? `Must not be earlier than ${min}.`;
  }

  if (max && value > max) {
    return messages.max ?? `Must not be later than ${max}.`;
  }

  return null;
}

/*
 * Today, from local date parts.
 *
 * Not toISOString().slice(0, 10), which converts to UTC first and hands a WIB
 * visitor yesterday's date for the first seven hours of every day.
 */
export function todayIso() {
  const now = new Date();
  const month = String(now.getMonth() + 1).padStart(2, "0");
  const day = String(now.getDate()).padStart(2, "0");

  return `${now.getFullYear()}-${month}-${day}`;
}

/**
 * Wire a rule set to an Inertia form.
 *
 * `rules` is { field: () => message | null }. A rule is a function rather than
 * a value so it can read other fields (the password pair) and reactive state
 * (whether a configurable field is currently required, which audience the
 * visitor chose).
 *
 * errorFor() is what the template binds to: it prefers the client message,
 * because that one is current, and falls back to whatever the server last
 * said.
 */
export function useClientValidation(form, rules) {
  const clientErrors = reactive({});

  function validateField(field) {
    const rule = rules[field];

    if (!rule) {
      return null;
    }

    const message = rule() ?? null;

    if (message) {
      clientErrors[field] = message;
    } else {
      delete clientErrors[field];
    }

    return message;
  }

  /* Returns the first offending field name, or null. */
  function validateAll() {
    let first = null;

    Object.keys(rules).forEach((field) => {
      if (validateField(field) && !first) {
        first = field;
      }
    });

    return first;
  }

  function clearField(field) {
    delete clientErrors[field];
  }

  function errorFor(field) {
    return clientErrors[field] ?? form.errors[field];
  }

  return { clientErrors, errorFor, validateField, validateAll, clearField };
}

/*
 * Bring one field into view and put the cursor in it.
 *
 * `data-field` sits on the wrapper, which is what can be scrolled to but is
 * not focusable, so the control inside it is looked up separately — a scroll
 * alone leaves the visitor to find and click the field they were sent to.
 */
export function focusField(field) {
  if (!field || typeof document === "undefined") {
    return;
  }

  const wrapper = document.querySelector(`[data-field="${field}"]`);

  if (!wrapper) {
    return;
  }

  wrapper.scrollIntoView({ behavior: "smooth", block: "center" });
  wrapper.querySelector("input, select, textarea")?.focus({ preventScroll: true });
}

/*
 * The same jump, for the first offending field. Inertia's errors arrive
 * without moving the page, and on a form this long the message can land well
 * above or below the fold.
 */
export function focusFirstError(field) {
  focusField(field);
}
