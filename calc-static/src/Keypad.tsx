import {
  Delete,
  Divide,
  Equal,
  Minus,
  Plus,
  X,
} from "lucide-react";
import type { Operator } from "./calculator";

type KeypadProps = {
  onDigit: (digit: string) => void;
  onDecimal: () => void;
  onOperator: (operator: Operator) => void;
  onEquals: () => void;
  onClear: () => void;
  onBackspace: () => void;
  onSign: () => void;
  onPercent: () => void;
};

export function Keypad({
  onDigit,
  onDecimal,
  onOperator,
  onEquals,
  onClear,
  onBackspace,
  onSign,
  onPercent,
}: KeypadProps) {
  return (
    <div className="calc-keys">
      <button type="button" className="key key-fn" onClick={onClear}>
        C
      </button>
      <button type="button" className="key key-fn" onClick={onSign} aria-label="Toggle sign">
        ±
      </button>
      <button type="button" className="key key-fn" onClick={onPercent} aria-label="Percent">
        %
      </button>
      <button
        type="button"
        className="key key-op"
        onClick={() => onOperator("÷")}
        aria-label="Divide"
      >
        <Divide size={20} strokeWidth={2.2} />
      </button>

      <button type="button" className="key" onClick={() => onDigit("7")}>
        7
      </button>
      <button type="button" className="key" onClick={() => onDigit("8")}>
        8
      </button>
      <button type="button" className="key" onClick={() => onDigit("9")}>
        9
      </button>
      <button
        type="button"
        className="key key-op"
        onClick={() => onOperator("×")}
        aria-label="Multiply"
      >
        <X size={20} strokeWidth={2.2} />
      </button>

      <button type="button" className="key" onClick={() => onDigit("4")}>
        4
      </button>
      <button type="button" className="key" onClick={() => onDigit("5")}>
        5
      </button>
      <button type="button" className="key" onClick={() => onDigit("6")}>
        6
      </button>
      <button
        type="button"
        className="key key-op"
        onClick={() => onOperator("−")}
        aria-label="Subtract"
      >
        <Minus size={20} strokeWidth={2.2} />
      </button>

      <button type="button" className="key" onClick={() => onDigit("1")}>
        1
      </button>
      <button type="button" className="key" onClick={() => onDigit("2")}>
        2
      </button>
      <button type="button" className="key" onClick={() => onDigit("3")}>
        3
      </button>
      <button
        type="button"
        className="key key-op"
        onClick={() => onOperator("+")}
        aria-label="Add"
      >
        <Plus size={20} strokeWidth={2.2} />
      </button>

      <button type="button" className="key key-zero" onClick={() => onDigit("0")}>
        0
      </button>
      <button type="button" className="key" onClick={onDecimal}>
        .
      </button>
      <button type="button" className="key key-fn" onClick={onBackspace} aria-label="Backspace">
        <Delete size={20} strokeWidth={2.2} />
      </button>
      <button type="button" className="key key-eq" onClick={onEquals} aria-label="Equals">
        <Equal size={20} strokeWidth={2.2} />
      </button>
    </div>
  );
}
