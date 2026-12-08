import { createContext, useCallback, useContext, useEffect, useState } from "react";
import api from "../lib/api";
import { useAuth } from "./AuthContext";

const MetaContext = createContext({ meta: null, reload: () => {} });

/** Dropdown data (barangays, years, rating standards, the office header) loaded once after login. */
export function MetaProvider({ children }) {
  const { user } = useAuth();
  const [meta, setMeta] = useState(null);

  const reload = useCallback(() => api.get("/meta").then((r) => setMeta(r.data)).catch(() => {}), []);

  useEffect(() => {
    if (user) reload();
    else setMeta(null);
  }, [user, reload]);

  return <MetaContext.Provider value={{ meta, reload }}>{children}</MetaContext.Provider>;
}

export const useMeta = () => useContext(MetaContext);
