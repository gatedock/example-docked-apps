import { useEffect, useState } from "react";
import { Calculator } from "lucide-react";
import { Display } from "./Display";
import { Keypad } from "./Keypad";
import {
  backspace,
  clearAll,
  equals,
  initialState,
  inputDecimal,
  inputDigit,
  percent,
  setOperator,
  toggleSign,
  type CalcState,
  type Operator,
} from "./calculator";

export type SignedInUser = {
  username?: string;
  name?: string;
};

type AppProps = {
  user?: SignedInUser;
};

function greeting(user?: SignedInUser): string | null {
  const name = user?.name?.trim() || user?.username?.trim();
  return name ? `Signed in as ${name}` : null;
}

export function App({ user }: AppProps) {
  const [state, setState] = useState<CalcState>(initialState);
  const hello = greeting(user);

  useEffect(() => {
    function onKey(event: KeyboardEvent) {
      if (event.metaKey || event.ctrlKey || event.altKey) {
        return;
      }
      const key = event.key;
      if (key >= "0" && key <= "9") {
        event.preventDefault();
        setState((current) => inputDigit(current, key));
        return;
      }
      if (key === ".") {
        event.preventDefault();
        setState((current) => inputDecimal(current));
        return;
      }
      const operators: Record<string, Operator> = {
        "+": "+",
        "-": "−",
        "*": "×",
        "/": "÷",
      };
      if (key in operators) {
        event.preventDefault();
        setState((current) => setOperator(current, operators[key]));
        return;
      }
      if (key === "Enter" || key === "=") {
        event.preventDefault();
        setState((current) => equals(current));
        return;
      }
      if (key === "Escape" || key === "c" || key === "C") {
        event.preventDefault();
        setState(clearAll());
        return;
      }
      if (key === "Backspace") {
        event.preventDefault();
        setState((current) => backspace(current));
        return;
      }
      if (key === "%") {
        event.preventDefault();
        setState((current) => percent(current));
      }
    }

    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, []);

  return (
    <div className="calc-static-root">
      <section className="calc-card" aria-label="Calculator">
        <header className="calc-header">
          <div className="calc-brand">
            <span className="calc-mark" aria-hidden="true">
              <Calculator size={18} strokeWidth={2.2} />
            </span>
            <div>
              <h1>Calculator</h1>
              {hello ? <p className="calc-hello">{hello}</p> : <p className="calc-hello">Client-side arithmetic</p>}
            </div>
          </div>
        </header>
        <Display expression={state.expression} value={state.display} />
        <Keypad
          onDigit={(digit) => setState((current) => inputDigit(current, digit))}
          onDecimal={() => setState((current) => inputDecimal(current))}
          onOperator={(operator) => setState((current) => setOperator(current, operator))}
          onEquals={() => setState((current) => equals(current))}
          onClear={() => setState(clearAll())}
          onBackspace={() => setState((current) => backspace(current))}
          onSign={() => setState((current) => toggleSign(current))}
          onPercent={() => setState((current) => percent(current))}
        />
      </section>
    </div>
  );
}
