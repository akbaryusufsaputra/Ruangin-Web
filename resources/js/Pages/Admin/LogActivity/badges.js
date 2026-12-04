/* Badge colour by the action's prefix, as the Filament log did. */
export function actionBadge(action = "") {
  if (action.startsWith("auth.")) return "badge-info";
  if (action.startsWith("package.")) return "badge-primary";
  if (action.startsWith("user.")) return "badge-warning";
  if (action.startsWith("config.") || action.startsWith("settings.")) return "badge-indigo";
  if (action.startsWith("pricebook.")) return "badge-success";
  return "badge-neutral";
}
