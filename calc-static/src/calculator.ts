export type Operator = "+" | "−" | "×" | "÷";

export type CalcState = {
  display: string;
  stored: number | null;
  operator: Operator | null;
  lastOperand: number | null;
  fresh: boolean;
  error: boolean;
  expression: string;
};

export const initialState: CalcState = {
  display: "0",
  stored: null,
  operator: null,
  lastOperand: null,
  fresh: true,
  error: false,
  expression: "",
};

const MAX_DIGITS = 12;

export function formatValue(value: number): string {
  if (!Number.isFinite(value)) {
    return "Error";
  }
  const rounded = Number.parseFloat(value.toPrecision(12));
  if (Object.is(rounded, -0)) {
    return "0";
  }
  const abs = Math.abs(rounded);
  if (abs !== 0 && (abs >= 1e12 || abs < 1e-9)) {
    return rounded.toExponential(6).replace(/\.?0+e/, "e");
  }
  const text = String(rounded);
  if (text.includes("e")) {
    return text;
  }
  const [whole, frac] = text.split(".");
  if (!frac) {
    return whole;
  }
  return `${whole}.${frac.slice(0, MAX_DIGITS)}`.replace(/\.?0+$/, "") || "0";
}

function parseDisplay(display: string): number {
  return Number(display);
}

function apply(left: number, operator: Operator, right: number): number {
  switch (operator) {
    case "+":
      return left + right;
    case "−":
      return left - right;
    case "×":
      return left * right;
    case "÷":
      return right === 0 ? Number.NaN : left / right;
  }
}

function fail(): CalcState {
  return {
    display: "Error",
    stored: null,
    operator: null,
    lastOperand: null,
    fresh: true,
    error: true,
    expression: "",
  };
}

export function inputDigit(state: CalcState, digit: string): CalcState {
  if (state.error) {
    return { ...initialState, display: digit, fresh: false };
  }
  if (state.fresh || state.display === "0") {
    return { ...state, display: digit, lastOperand: null, fresh: false };
  }
  const digits = state.display.replace("-", "").replace(".", "");
  if (digits.length >= MAX_DIGITS) {
    return state;
  }
  return { ...state, display: state.display + digit, fresh: false };
}

export function inputDecimal(state: CalcState): CalcState {
  if (state.error) {
    return { ...initialState, display: "0.", fresh: false };
  }
  if (state.fresh) {
    return { ...state, display: "0.", lastOperand: null, fresh: false };
  }
  if (state.display.includes(".")) {
    return state;
  }
  return { ...state, display: `${state.display}.`, fresh: false };
}

export function clearAll(): CalcState {
  return initialState;
}

export function backspace(state: CalcState): CalcState {
  if (state.error || state.fresh) {
    return state.error ? initialState : state;
  }
  const next = state.display.slice(0, -1);
  if (next === "" || next === "-" || next === "-0") {
    return { ...state, display: "0", fresh: true };
  }
  return { ...state, display: next };
}

export function toggleSign(state: CalcState): CalcState {
  if (state.error || state.display === "0") {
    return state;
  }
  if (state.display.startsWith("-")) {
    return { ...state, display: state.display.slice(1), fresh: false };
  }
  return { ...state, display: `-${state.display}`, fresh: false };
}

export function percent(state: CalcState): CalcState {
  if (state.error) {
    return state;
  }
  const current = parseDisplay(state.display);
  const value =
    state.stored !== null && state.operator
      ? (state.stored * current) / 100
      : current / 100;
  return {
    ...state,
    display: formatValue(value),
    lastOperand: null,
    fresh: true,
  };
}

export function setOperator(state: CalcState, operator: Operator): CalcState {
  if (state.error) {
    return state;
  }
  const current = parseDisplay(state.display);
  if (state.stored !== null && state.operator && !state.fresh) {
    const result = apply(state.stored, state.operator, current);
    if (!Number.isFinite(result)) {
      return fail();
    }
    return {
      display: formatValue(result),
      stored: result,
      operator,
      lastOperand: null,
      fresh: true,
      error: false,
      expression: `${formatValue(result)} ${operator}`,
    };
  }
  return {
    ...state,
    stored: current,
    operator,
    lastOperand: null,
    fresh: true,
    expression: `${formatValue(current)} ${operator}`,
  };
}

export function equals(state: CalcState): CalcState {
  if (state.error || state.operator === null || state.stored === null) {
    return state;
  }
  const current =
    state.fresh && state.lastOperand !== null
      ? state.lastOperand
      : parseDisplay(state.display);
  const result = apply(state.stored, state.operator, current);
  if (!Number.isFinite(result)) {
    return fail();
  }
  return {
    display: formatValue(result),
    stored: result,
    operator: state.operator,
    lastOperand: current,
    fresh: true,
    error: false,
    expression: `${formatValue(state.stored)} ${state.operator} ${formatValue(current)} =`,
  };
}
