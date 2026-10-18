/**
 * Where a table row's "⋮" menu opens: downward, except on the last row of a table with a few rows,
 * where it opens upward so the menu is never cut off by the bottom of the table or page.
 */
export const menuPlacement = (index, total) => (total > 2 && index === total - 1 ? 'top-end' : 'bottom-end')
