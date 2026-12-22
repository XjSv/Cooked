// Browser globals the specs read inside page.evaluate().
interface TinyMCEEditor {
  getContent: (args?: { format?: string }) => string;
  setContent: (content: string) => void;
  initialized?: boolean;
}

interface Window {
  tinyMCE: {
    get: (id: string) => TinyMCEEditor | null;
    editors: { [key: string]: unknown };
  };
  cookedLayoutEditor: (id: string) => { getContent: () => string; setContent: (content: string) => void };
  jQuery: (element: Element) => { data: (key: string, value: string) => void };
  xssTriggered?: boolean;
}
