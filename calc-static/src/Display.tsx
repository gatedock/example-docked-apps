type DisplayProps = {
  expression: string;
  value: string;
};

export function Display({ expression, value }: DisplayProps) {
  return (
    <div className="calc-display" aria-live="polite">
      <div className="calc-expression">{expression || "\u00a0"}</div>
      <div className="calc-value">{value}</div>
    </div>
  );
}
