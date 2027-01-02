/* WedTrust.lk site words in one place.
   Change the text here and the home page follows. Keep the quotes and commas.
   Stage keys (preshoot, setting, poruwa, wedding, homecoming) must match STAGES in api/index.php. */
window.WT = {
  // WedTrust's own phone number, shown in the footer and on the For vendors page (call and WhatsApp).
  // phone is how it reads; intl is the same number with 94 and without the first 0.
  contact: { phone: "074 192 0960", intl: "94741920960" },
  hero: {
    script: "Your wedding,",
    title: "planned with trust.",
    sinhala: "ඔබේ මංගල්‍යය, විශ්වාසයෙන්",
    sub: "Venues, poruwa and decor, bridal dressing, photographers, music and wedding cars. Every vendor for your day, with reviews from real couples."
  },
  // The line under the home page hero. {n} becomes the number of live vendors.
  trust: ["{n} verified vendors", "Reviews only from confirmed couples", "Vendors can't buy or remove reviews", "Free, no commission"],
  journey: {
    label: "Everyone you need, in one programme",
    title: "From the poruwa to the homecoming.",
    sub: "Each part of the day, with the vendors who make it happen. The photos come from WedTrust vendors' own albums."
  },
  // One row per part of the wedding day. cats use the category names from CATS in index.html.
  stages: [
    { key: "preshoot",   name: "Pre-shoot",       cats: ["Photography", "Videography"] },
    { key: "setting",    name: "The setting",     cats: ["Venue", "Decor"] },
    { key: "poruwa",     name: "The poruwa",      cats: ["Decor", "Makeup", "Music"] },
    { key: "wedding",    name: "The wedding day", cats: ["Photography", "Videography", "Makeup"] },
    { key: "homecoming", name: "Homecoming",      cats: ["Venue", "Cars", "Music"] }
  ]
};
