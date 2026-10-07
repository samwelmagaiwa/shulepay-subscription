import { CSpinner, CCloseButton } from '@coreui/vue'
import { i18n } from './index'

/**
 * CoreUI ships two accessible labels in English only — the spinner's
 * visually-hidden "Loading..." and the close button's aria-label "Close" — so a
 * Swahili session still announced them in English on every spinner and modal.
 * A function default is evaluated per component instance, so the label follows
 * the language in force when the component is created.
 */
export function localiseCoreUi() {
  CSpinner.props.visuallyHiddenLabel = {
    ...CSpinner.props.visuallyHiddenLabel,
    default: () => i18n.global.t('common.loading'),
  }
  CCloseButton.props.ariaLabel = {
    ...CCloseButton.props.ariaLabel,
    default: () => i18n.global.t('common.close'),
  }
}
