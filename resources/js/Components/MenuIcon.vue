<!--
  Sidebar icons, one per top-level `uniqid` in config/main-menu.php.

  All of them are 24×24 line icons drawn with `currentColor` at stroke-width 2,
  so the active state recolours them for free and nothing has to be redrawn to
  match the palette. Children in the menu are marked with a dot, not an icon,
  so only top-level entries need a branch here — and every top-level entry
  needs one, or it falls back to the exclamation mark at the bottom.

  One picture may serve two entries when they never share a sidebar (the
  sponsor's Assign Hotel and the participant's Hotel Reservation); two
  entries in the same sidebar must not look alike.
-->
<template>
  <!-- Dashboard -->
  <svg
    v-if="icon === 'menuDashboard'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="3" y="3" width="7" height="7" rx="1" />
    <rect x="14" y="3" width="7" height="7" rx="1" />
    <rect x="3" y="14" width="7" height="7" rx="1" />
    <rect x="14" y="14" width="7" height="7" rx="1" />
  </svg>

  <!-- My Dashboard — a badge on a lanyard, the participant's own view.
       Deliberately not the four-square grid: that one is the organiser's
       Dashboard, and two entries must not carry the same picture. -->
  <svg
    v-else-if="icon === 'menuMyDashboard'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M9 3h6l-1 3h-4z" />
    <rect x="4" y="6" width="16" height="15" rx="2" />
    <circle cx="12" cy="12" r="2" />
    <path d="M8.5 17.5a3.5 3.5 0 0 1 7 0" />
  </svg>

  <!-- Buy Package — a parcel -->
  <svg
    v-else-if="icon === 'menuMyPackage'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M21 8v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8" />
    <rect x="2" y="4" width="20" height="4" rx="1" />
    <line x1="12" y1="4" x2="12" y2="20" />
  </svg>

  <!-- Buy Add-on — a plus inside a circle. The sponsor's Buy Additional
       Program is the same act for someone else. -->
  <svg
    v-else-if="icon === 'menuMyAddOn' || icon === 'menuSponsorAddOn'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <circle cx="12" cy="12" r="9" />
    <line x1="12" y1="8" x2="12" y2="16" />
    <line x1="8" y1="12" x2="16" y2="12" />
  </svg>

  <!-- My Schedule — a calendar page with a clock hand, so it reads as "when"
       rather than repeating the plain calendar used elsewhere. -->
  <svg
    v-else-if="icon === 'menuMySchedule'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M21 10.5V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h6" />
    <line x1="16" y1="2" x2="16" y2="6" />
    <line x1="8" y1="2" x2="8" y2="6" />
    <line x1="3" y1="10" x2="21" y2="10" />
    <circle cx="17.5" cy="17.5" r="4.5" />
    <polyline points="17.5 15.5 17.5 17.5 19 18.5" />
  </svg>

  <!-- Hotel Reservation — a bed -->
  <svg
    v-else-if="['menuMyHotel', 'menuHotelBooking', 'menuSponsorHotel'].includes(icon)"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M3 18V6" />
    <path d="M3 12h18a2 2 0 0 1 2 2v4" />
    <path d="M7 12V9h4a2 2 0 0 1 2 2v1" />
  </svg>

  <!-- My Orders — a receipt with a torn edge; the exhibitor's booth orders
       too -->
  <svg
    v-else-if="icon === 'menuMyOrder' || icon === 'menuExhibitorBoothOrders'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M5 3h14v18l-2.5-1.5L14 21l-2-1.5L10 21l-2.5-1.5L5 21z" />
    <line x1="9" y1="8" x2="15" y2="8" />
    <line x1="9" y1="12" x2="15" y2="12" />
  </svg>

  <!-- Abstract Submission — the participant's own submitted paper, a
       document with a folded corner. A distinct uniqid from the admin
       organiser's "menuAbstract" icon, which is a different area. -->
  <svg
    v-else-if="icon === 'menuMyAbstract'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M14 3v5a1 1 0 0 0 1 1h5" />
    <path d="M6 3h8l5 5v11a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z" />
    <line x1="8" y1="13" x2="16" y2="13" />
    <line x1="8" y1="17" x2="13" y2="17" />
  </svg>


  <!-- Sponsor Dashboard — a handshake, the sponsor's own view. Deliberately
       neither the organiser's grid nor the participant's lanyard: three
       dashboards, three pictures. -->
  <svg
    v-else-if="icon === 'menuSponsorDashboard'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M11 17l-2 2a1.5 1.5 0 0 1-2.1-2.1l4.6-4.6a2 2 0 0 1 2.8 0l1.2 1.2" />
    <path d="M13 7l2-2a1.5 1.5 0 0 1 2.1 2.1L12.5 11.7" />
    <path d="M2 10l4-4" />
    <path d="M18 14l4 4" />
  </svg>

  <!-- Buy Sponsor Package — a parcel carrying several people, as distinct
       from the participant's single parcel. -->
  <svg
    v-else-if="icon === 'menuSponsorPackage'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="2" y="3" width="20" height="4" rx="1" />
    <path d="M21 7v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7" />
    <circle cx="9" cy="12" r="1.6" />
    <circle cx="15" cy="12" r="1.6" />
    <path d="M6 17.5a3 3 0 0 1 6 0" />
    <path d="M12 17.5a3 3 0 0 1 6 0" />
  </svg>

  <!-- My Transactions — a stack of receipts, one invoice covering several
       registrations. -->
  <svg
    v-else-if="icon === 'menuSponsorOrder'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M8 2h11v16l-2.2-1.3L14.6 18l-1.8-1.3L11 18l-2.2-1.3L8 18z" />
    <line x1="11" y1="7" x2="16" y2="7" />
    <line x1="11" y1="11" x2="16" y2="11" />
    <path d="M5 5v15a2 2 0 0 0 2 2h9" />
  </svg>

  <!-- Participant Sponsor List — people with a stamp of approval on them. -->
  <svg
    v-else-if="icon === 'menuParticipantSponsor'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <circle cx="9" cy="8" r="3.2" />
    <path d="M3 20a6 6 0 0 1 12 0" />
    <circle cx="18" cy="15" r="4.5" />
    <polyline points="16.2 15 17.6 16.5 20 13.8" />
  </svg>

  <!-- Abstract — a submitted paper -->
  <svg
    v-else-if="icon === 'menuAbstract'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
    <polyline points="14 2 14 8 20 8" />
    <line x1="8" y1="13" x2="16" y2="13" />
    <line x1="8" y1="17" x2="13" y2="17" />
  </svg>

  <!-- Poster — a picture on a stand, as a poster is presented. The admin's
       Poster and the participant's Poster Submission share it; the plain
       image frame belongs to Gallery, which sits in the same admin sidebar. -->
  <svg
    v-else-if="icon === 'menuPoster' || icon === 'menuMyPoster'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="4" y="2" width="16" height="13" rx="1" />
    <circle cx="9" cy="6.5" r="1.2" />
    <path d="M20 11.5l-4-4-7 7" />
    <path d="M12 15v6" />
    <path d="M8 22l4-2 4 2" />
  </svg>

  <!-- Programs — the schedule the whole event hangs off -->
  <svg
    v-else-if="icon === 'menuPrograms'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="3" y="4" width="18" height="18" rx="2" />
    <path d="M16 2v4M8 2v4M3 10h18" />
    <path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01" />
  </svg>

  <!-- Doorprize — a gift being drawn -->
  <svg
    v-else-if="icon === 'menuDoorprize'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="3" y="8" width="18" height="4" rx="1" />
    <path d="M12 8v13M4 12v6a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-6" />
    <path d="M12 8c-1.5 0-3-1-3-2.5A2.5 2.5 0 0 1 11.5 3c1.5 0 2.5 2 2.5 5z" />
    <path d="M12 8c1.5 0 3-1 3-2.5A2.5 2.5 0 0 0 12.5 3c-1.5 0-2.5 2-2.5 5z" />
  </svg>

  <!-- Venue & Rooms — the building everything happens in -->
  <svg
    v-else-if="icon === 'menuVenue'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="4" y="3" width="16" height="18" rx="2" />
    <path d="M9 7h.01M15 7h.01M9 11h.01M15 11h.01" />
    <path d="M10 21v-3h4v3" />
  </svg>

  <!-- My Feedback — a conversation with a rating star -->
  <svg v-else-if="icon === 'menuMyFeedback'" :width="size" :height="size"
    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
    stroke-linecap="round" stroke-linejoin="round">
    <path d="M21 11a8 8 0 0 1-8 8H7l-4 3V11a9 9 0 0 1 18 0Z" />
    <path d="m12 6 1.5 3 3.5.5-2.5 2.5.6 3.5L12 14l-3.1 1.5.6-3.5L7 9.5l3.5-.5Z" />
  </svg>

  <!-- Feedback — a questionnaire on a clipboard -->
  <svg
    v-else-if="icon === 'menuFeedback'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="8" y="2" width="8" height="4" rx="1" />
    <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
    <line x1="9" y1="12" x2="15" y2="12" />
    <line x1="9" y1="16" x2="13" y2="16" />
  </svg>

  <!-- Pengumuman — a megaphone -->
  <svg
    v-else-if="icon === 'menuAnnouncement'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M3 11v3a1 1 0 0 0 1 1h3l11 4V6L7 10H4a1 1 0 0 0-1 1z" />
    <path d="M8 15v3a2.5 2.5 0 0 0 5 0v-1" />
    <path d="M21 11v3" />
  </svg>

  <!-- My Assignment — a speaker at a lectern -->
  <svg
    v-else-if="icon === 'menuAssignment'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <circle cx="12" cy="4" r="2" />
    <path d="M9 21v-6l-2-4 5-3 5 3-2 4v6" />
    <path d="M4 12h4M16 12h4" />
  </svg>

  <!-- Abstract Scoring — a clipboard with a checkmark, the reviewer's own
       grading screen. Distinct from menuMyAbstract (the participant's
       submission icon) and menuAbstract (the admin's abstract management
       icon) — three different areas, three different pictures. -->
  <svg
    v-else-if="icon === 'menuAbstractScoring'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M9 4h6a1 1 0 0 1 1 1v1H8V5a1 1 0 0 1 1-1z" />
    <path d="M6 6h12v13a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6z" />
    <path d="M9 13l2 2 4-4" />
  </svg>

  <!-- History Upload Faculty — a document arriving, with a clock -->
  <svg
    v-else-if="icon === 'menuHistoryUploadFaculty'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h4" />
    <path d="M14 3v4a1 1 0 0 0 1 1h4V6.5L15.5 3H14Z" />
    <circle cx="17" cy="17" r="4" />
    <path d="M17 15.4V17l1.1 1.1" />
  </svg>

  <!-- User — a group of people. The sponsor's My Participants is also a
       list of people, in a sidebar that never shows User. -->
  <svg
    v-else-if="icon === 'menuUser' || icon === 'menuSponsorParticipant'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
    <circle cx="9" cy="7" r="4" />
    <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
    <path d="M16 3.13a4 4 0 0 1 0 7.75" />
  </svg>

  <!-- Participant — the badge a participant wears -->
  <svg
    v-else-if="icon === 'menuParticipant'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="3" y="4" width="18" height="16" rx="2" />
    <circle cx="9" cy="10" r="2" />
    <path d="M6 16c.7-1.5 1.8-2.2 3-2.2s2.3.7 3 2.2" />
    <line x1="15" y1="9" x2="18" y2="9" />
    <line x1="15" y1="13" x2="18" y2="13" />
  </svg>

  <!-- PIC Sponsor — the sponsoring company, and the person behind it -->
  <svg
    v-else-if="icon === 'menuPicSponsor'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M3 21V6a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v15" />
    <path d="M13 10h7a1 1 0 0 1 1 1v10" />
    <path d="M2 21h20" />
    <line x1="6" y1="9" x2="7" y2="9" />
    <line x1="9" y1="9" x2="10" y2="9" />
    <line x1="6" y1="13" x2="7" y2="13" />
    <line x1="9" y1="13" x2="10" y2="13" />
    <path d="M16 14h2" />
    <path d="M16 18h2" />
  </svg>

  <!-- Board of Member — a named, honoured list -->
  <svg
    v-else-if="icon === 'menuBoardOfMember'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <circle cx="12" cy="8" r="6" />
    <polyline points="8.2 13.9 7 22 12 19 17 22 15.8 13.9" />
  </svg>

  <!-- Division — the groups the board is split into -->
  <svg
    v-else-if="icon === 'menuDivision'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="9" y="2" width="6" height="5" rx="1" />
    <rect x="2" y="16" width="6" height="5" rx="1" />
    <rect x="16" y="16" width="6" height="5" rx="1" />
    <path d="M12 7v3" />
    <path d="M5 16v-2a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v2" />
  </svg>

  <!-- Site Menu — the public site's own navigation -->
  <svg
    v-else-if="icon === 'menuSiteMenu'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="3" y="3" width="18" height="18" rx="2" />
    <line x1="3" y1="8" x2="21" y2="8" />
    <line x1="7" y1="12" x2="17" y2="12" />
    <line x1="7" y1="16" x2="13" y2="16" />
  </svg>

  <!-- Preview Frontend — a browser window with a layout inside -->
  <svg
    v-else-if="icon === 'menuFrontend'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="2" y="3" width="20" height="18" rx="2" />
    <line x1="2" y1="8" x2="22" y2="8" />
    <rect x="6" y="11" width="6" height="6" rx="1" />
    <line x1="15" y1="12" x2="18" y2="12" />
    <line x1="15" y1="16" x2="18" y2="16" />
  </svg>

  <!-- Gallery — a stack of photos, a collection rather than one picture -->
  <svg
    v-else-if="icon === 'menuGallery'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="7" y="7" width="14" height="14" rx="2" />
    <path d="M3 17V5a2 2 0 0 1 2-2h12" />
    <circle cx="11.5" cy="11.5" r="1.5" />
    <path d="M21 17l-4-4-6.5 6.5" />
  </svg>

  <!-- Partner — the companies shown alongside the event -->
  <svg
    v-else-if="icon === 'menuPartner'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="2" y="7" width="20" height="14" rx="2" />
    <path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2" />
    <line x1="2" y1="13" x2="22" y2="13" />
  </svg>

  <!-- Term & Service — the agreed document -->
  <svg
    v-else-if="icon === 'menuTermService'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
    <polyline points="14 2 14 8 20 8" />
    <polyline points="9 15 11 17 15 12" />
  </svg>

  <!-- Role — what a role is allowed to reach -->
  <svg
    v-else-if="icon === 'menuRole'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
    <polyline points="9 12 11 14 15 10" />
  </svg>

  <!-- Feature — a puzzle piece, one bundle of access rights -->
  <svg
    v-else-if="icon === 'menuFeature'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M19.44 13.5a2.5 2.5 0 1 0 0-3H18V7a1 1 0 0 0-1-1h-3.5V4.56a2.5 2.5 0 1 0-3 0V6H7a1 1 0 0 0-1 1v3.5h1.44a2.5 2.5 0 1 1 0 3H6V17a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1v-3.5z" />
  </svg>

  <!-- Edition — stacked layers, features grouped into one deal -->
  <svg
    v-else-if="icon === 'menuEdition'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <polygon points="12 2 2 7 12 12 22 7 12 2" />
    <polyline points="2 17 12 22 22 17" />
    <polyline points="2 12 12 17 22 12" />
  </svg>

  <!-- Setup Project — sliders, the installation's own configuration -->
  <svg
    v-else-if="icon === 'menuSetupProject'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <line x1="4" y1="21" x2="4" y2="14" />
    <line x1="4" y1="10" x2="4" y2="3" />
    <line x1="12" y1="21" x2="12" y2="12" />
    <line x1="12" y1="8" x2="12" y2="3" />
    <line x1="20" y1="21" x2="20" y2="16" />
    <line x1="20" y1="12" x2="20" y2="3" />
    <line x1="1" y1="14" x2="7" y2="14" />
    <line x1="9" y1="8" x2="15" y2="8" />
    <line x1="17" y1="16" x2="23" y2="16" />
  </svg>

  <!-- Settings -->
  <svg
    v-else-if="icon === 'menuSettings'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <line x1="4" y1="21" x2="4" y2="14" />
    <line x1="4" y1="10" x2="4" y2="3" />
    <line x1="12" y1="21" x2="12" y2="12" />
    <line x1="12" y1="8" x2="12" y2="3" />
    <line x1="20" y1="21" x2="20" y2="16" />
    <line x1="20" y1="12" x2="20" y2="3" />
    <line x1="1" y1="14" x2="7" y2="14" />
    <line x1="9" y1="8" x2="15" y2="8" />
    <line x1="17" y1="16" x2="23" y2="16" />
  </svg>

  <!-- Activity Log — history, not another document -->
  <svg
    v-else-if="icon === 'menuLogActivity'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <polyline points="2 4 2 10 8 10" />
    <path d="M4.51 15a9 9 0 1 0 2.13-9.36L2 10" />
    <polyline points="12 8 12 12 14.5 13.5" />
  </svg>

  <!-- Exhibitor — a storefront with an awning. The exhibitor's own dashboard
       and the organiser's Exhibitor list never share a sidebar. -->
  <svg
    v-else-if="icon === 'menuExhibitor' || icon === 'menuExhibitorDashboard'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M3 9l1.5-5h15L21 9" />
    <path d="M3 9a3 3 0 0 0 6 0a3 3 0 0 0 6 0a3 3 0 0 0 6 0" />
    <path d="M5 12v9h14v-9" />
    <path d="M10 21v-5h4v5" />
  </svg>

  <!-- Buy Booth — a floor plan, since a booth is bought as a spot on it -->
  <svg
    v-else-if="icon === 'menuExhibitorBuyBooth'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="3" y="3" width="18" height="18" rx="2" />
    <path d="M3 9h18" />
    <path d="M9 9v12" />
    <path d="M15 15h.01" />
  </svg>

  <!-- Additional Purchase — a shopping bag with a plus: more bought on top -->
  <svg
    v-else-if="icon === 'menuAdditionalPurchase'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z" />
    <line x1="3" y1="6" x2="21" y2="6" />
    <line x1="12" y1="10" x2="12" y2="17" />
    <line x1="8.5" y1="13.5" x2="15.5" y2="13.5" />
  </svg>

  <!-- Staff & Badge — a lanyard badge with its QR code -->
  <svg
    v-else-if="icon === 'menuStaff'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M8 2l4 4 4-4" />
    <rect x="5" y="6" width="14" height="16" rx="2" />
    <line x1="9" y1="10" x2="15" y2="10" />
    <rect x="9" y="13" width="6" height="5" rx="1" />
  </svg>

  <!-- Custom Transaction — a banknote: a bill raised by hand -->
  <svg
    v-else-if="icon === 'menuCustomTransaction'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <rect x="2" y="6" width="20" height="12" rx="2" />
    <circle cx="12" cy="12" r="2.5" />
    <path d="M6 12h.01M18 12h.01" />
  </svg>

  <!-- The four reports, each its own chart so they can be told apart in a
       stack: Participant a bar chart (counts), Hotel a pie (occupancy),
       PIC Sponsor a rising line (sales), Research a flask. -->
  <svg
    v-else-if="icon === 'menuParticipantReport'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <line x1="3" y1="21" x2="21" y2="21" />
    <rect x="5" y="11" width="3" height="7" />
    <rect x="10.5" y="6" width="3" height="12" />
    <rect x="16" y="13" width="3" height="5" />
  </svg>

  <svg
    v-else-if="icon === 'menuHotelReport'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M21.2 15.9A10 10 0 1 1 8 2.8" />
    <path d="M22 12A10 10 0 0 0 12 2v10z" />
  </svg>

  <svg
    v-else-if="icon === 'menuPicSponsorReport'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <polyline points="22 7 13.5 15.5 8.5 10.5 2 17" />
    <polyline points="16 7 22 7 22 13" />
  </svg>

  <svg
    v-else-if="icon === 'menuResearchReport'"
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M9 3h6" />
    <path d="M10 3v6l-5.6 9.5A2 2 0 0 0 6.1 21.5h11.8a2 2 0 0 0 1.7-3L14 9V3" />
    <path d="M7 15h10" />
  </svg>

  <!-- Fallback: a top-level entry without an icon branch above -->
  <svg
    v-else
    xmlns="http://www.w3.org/2000/svg"
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="2"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <circle cx="12" cy="12" r="10" />
    <line x1="12" y1="8" x2="12" y2="12" />
    <line x1="12" y1="16" x2="12.01" y2="16" />
  </svg>
</template>

<script>
export default {
  name: "MenuIcon",
  props: {
    uniqid: {
      type: String,
      required: true,
    },
    size: {
      type: [String, Number],
      default: 16,
    },
  },
  computed: {
    /* SketYuk! menu ids drawn with an existing med-expo picture. */
    icon() {
      return ICON_ALIAS[this.uniqid] ?? this.uniqid;
    },
  },
};

const ICON_ALIAS = {
  menuMobileUser: "menuParticipant",
  menuInstallation: "menuStaff",
  menuAnalyticsEvent: "menuResearchReport",
  menuPackage: "menuSponsorPackage",
  menuTransaction: "menuSponsorOrder",
  menuAppConfig: "menuSettings",
  menuAppVersion: "menuHistoryUploadFaculty",
  menuAppError: "menuParticipantReport",
  menuTicket: "menuMyFeedback",
  menuContest: "menuMyPackage",
  menuReferralCode: "menuDoorprize",
  menuContent: "menuFrontend",
  menuProject: "menuPrograms",
  menuPricebook: "menuCustomTransaction",
  menuMaterialSuggestion: "menuResearchReport",
  menuAhsp: "menuMyAbstract",
  menuPriceList: "menuParticipantReport",
  menuRegion: "menuVenue",
  menuWhatsappSetting: "menuSiteMenu",
};
</script>
