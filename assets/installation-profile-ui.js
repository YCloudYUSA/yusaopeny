/**
 * @file
 * Profile presets and configuration UI.
 */
(function (Drupal, once) {

  'use strict';

  // The tooltip used to sit 15px below its anchor; keep that gap.
  const TOOLTIP_GAP = 15;

  let tooltipCount = 0;

  /**
   * Handler for tooltips between profiles and for package descriptions.
   */
  Drupal.behaviors.openy_profile_preset = {
    attach(context) {
      once('openyTooltip', '.tooltip-helper > a', context).forEach(attachTooltip);
      once('openyPackageDialog', '.package > a', context).forEach(attachPackageDialog);
    },
  };

  /**
   * Handler for the iframes of the profile pages.
   */
  Drupal.behaviors.iframe_wrapper = {
    attach(context) {
      once('iframeWrapper', 'iframe', context).forEach(wrapIframe);
    },
  };

  /**
   * Builds the tooltip of one link and shows it on hover and focus.
   *
   * @param {HTMLAnchorElement} link
   *   The link that carries the tooltip.
   */
  function attachTooltip(link) {
    const tooltip = createTooltip(link);
    link.setAttribute('aria-describedby', tooltip.id);
    link.addEventListener('mouseenter', () => showTooltip(link, tooltip));
    link.addEventListener('focus', () => showTooltip(link, tooltip));
    link.addEventListener('mouseleave', () => hideTooltip(tooltip));
    link.addEventListener('blur', () => hideTooltip(tooltip));
  }

  /**
   * Creates the hidden tooltip element with the contents of the link.
   *
   * @param {HTMLAnchorElement} link
   *   The link whose sibling holds the tooltip contents.
   *
   * @return {HTMLDivElement}
   *   The tooltip element, appended to the body.
   */
  function createTooltip(link) {
    const contents = link.parentNode.querySelector('.tooltip-helper-contents');
    const tooltip = document.createElement('div');
    tooltipCount += 1;
    tooltip.id = `openy-tooltip-${tooltipCount}`;
    tooltip.className = 'openy-tooltip';
    tooltip.setAttribute('role', 'tooltip');
    tooltip.innerHTML = contents ? contents.innerHTML : '';
    // The body, not the link's parent, holds it: a parent with overflow
    // hidden would clip it.
    tooltip.hidden = true;
    document.body.appendChild(tooltip);
    return tooltip;
  }

  /**
   * Places the tooltip below the link and shows it.
   *
   * @param {HTMLAnchorElement} link
   *   The link the tooltip belongs to.
   * @param {HTMLDivElement} tooltip
   *   The tooltip element.
   */
  function showTooltip(link, tooltip) {
    // shortcut: no flip at the viewport edges as the old widget had, upgrade if a tooltip clips on a phone.
    const rect = link.getBoundingClientRect();
    tooltip.style.left = `${rect.left + window.scrollX}px`;
    tooltip.style.top = `${rect.bottom + window.scrollY + TOOLTIP_GAP}px`;
    tooltip.hidden = false;
  }

  /**
   * Hides the tooltip.
   *
   * @param {HTMLDivElement} tooltip
   *   The tooltip element.
   */
  function hideTooltip(tooltip) {
    tooltip.hidden = true;
  }

  /**
   * Opens the description of a package in a modal dialog on click.
   *
   * @param {HTMLAnchorElement} link
   *   The package link.
   */
  function attachPackageDialog(link) {
    let dialog = null;
    link.addEventListener('click', (event) => {
      event.preventDefault();
      dialog = dialog || createPackageDialog(link);
      dialog.showModal();
    });
  }

  /**
   * Creates the dialog of a package from its description element.
   *
   * @param {HTMLAnchorElement} link
   *   The package link; its sibling holds the description.
   *
   * @return {object}
   *   The Drupal dialog object.
   */
  function createPackageDialog(link) {
    const description = link.parentNode.querySelector('.package-description');
    return Drupal.dialog(description, {
      classes: {
        'ui-dialog': 'dialog-package',
        'ui-dialog-titlebar': 'dialog-package-titlebar',
        'ui-dialog-title': 'dialog-package-title',
        'ui-dialog-titlebar-close': 'dialog-package-titlebar-close',
        'ui-dialog-content': 'dialog-package-content',
      },
      height: 'auto',
      resizable: false,
      title: link.textContent,
      width: window.innerWidth > 480 ? 480 : 300,
    });
  }

  /**
   * Keeps an iframe at its aspect ratio and wraps it.
   *
   * @param {HTMLIFrameElement} iframe
   *   The iframe to wrap.
   */
  function wrapIframe(iframe) {
    const ratio = (100 * iframe.clientHeight) / iframe.clientWidth;
    const wrapper = document.createElement('div');
    wrapper.className = 'iframe-wrapper';
    iframe.before(wrapper);
    wrapper.appendChild(iframe);
    // shortcut: the padding goes on the iframe, as the old chained call did
    // (wrap() returned the iframe); moving it to the wrapper needs a CSS check.
    iframe.style.paddingBottom = `${ratio}%`;
  }

})(Drupal, once);
