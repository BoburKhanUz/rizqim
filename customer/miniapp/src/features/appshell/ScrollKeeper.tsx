import { Component } from 'react';
import { useLocation, useNavigationType, type Location } from 'react-router-dom';
import { createScrollMemory, createScrollRestorer, markPlaced, scrollTarget, type NavigationAction, type ScrollView } from './scroll';

const page: ScrollView = {
  scrollTo(y) {
    if (Math.round(window.scrollY) === Math.round(y)) return;
    markPlaced(y);
    window.scrollTo({ top: y, behavior: 'instant' });
  },
  reach: () => document.documentElement.scrollHeight - window.innerHeight,
  onGrow(listener) {
    if (typeof ResizeObserver === 'undefined') return () => {};
    const observer = new ResizeObserver(listener);
    observer.observe(document.body);
    return () => observer.disconnect();
  },
  onUserInput(listener) {
    const events = ['touchstart', 'wheel', 'keydown'] as const;
    for (const event of events) window.addEventListener(event, listener, { passive: true });
    // The page's own scrollbar (Telegram on a computer): a press on it is nobody's click
    const onScrollbar = (event: MouseEvent) => {
      if (event.target === document.documentElement && event.clientX >= document.documentElement.clientWidth) listener();
    };
    window.addEventListener('mousedown', onScrollbar);
    return () => {
      for (const event of events) window.removeEventListener(event, listener);
      window.removeEventListener('mousedown', onScrollbar);
    };
  },
};

const memory = createScrollMemory();
const restorer = createScrollRestorer(page);

interface Props {
  location: Location;
  action: NavigationAction;
}

// A class for getSnapshotBeforeUpdate: the one moment when the next page is ready but the old one is still on the
// screen, so its position can be read (once, with a clean layout) however it was left.
class Keeper extends Component<Props> {
  // The browser must not move the page on "back" itself: it would do so before the page is there. Given back when the
  // page is left, so a reload keeps its place as it always did
  private ownRestoration = () => {
    window.history.scrollRestoration = 'auto';
  };
  private takeRestoration = () => {
    window.history.scrollRestoration = 'manual';
  };

  componentDidMount() {
    this.takeRestoration();
    window.addEventListener('pagehide', this.ownRestoration);
    window.addEventListener('pageshow', this.takeRestoration);
  }

  componentWillUnmount() {
    window.removeEventListener('pagehide', this.ownRestoration);
    window.removeEventListener('pageshow', this.takeRestoration);
    this.ownRestoration();
    restorer.stop();
  }

  getSnapshotBeforeUpdate(previous: Props): null {
    if (previous.location.key !== this.props.location.key) {
      memory.save(previous.location, restorer.pending() ?? window.scrollY);
    }
    return null;
  }

  componentDidUpdate(previous: Props) {
    if (previous.location.key === this.props.location.key) return;
    const target = scrollTarget(memory, previous.location, this.props.location, this.props.action);
    if (target !== null) restorer.go(target);
  }

  render() {
    return null;
  }
}

/** Keeps every page's place (App.tsx, inside the router). */
export function ScrollKeeper() {
  return <Keeper location={useLocation()} action={useNavigationType()} />;
}
