/* Mbn v1.53.0 / 29.11.2026 | https://mbn.li | Copyright (c) 2016-2026 Mikołaj Błajek | https://mbn.li/LICENSE */
type MbnArg = number | bigint | boolean | null | undefined | string | Mbn;

type MbnOneArgFn = "set" | "abs" | "inva" | "invm" | "ceil" | "floor" | "sqrt" | "round" | "sgn" | "intp" | "fact";

type MbnTwoArgFn = "min" | "max" | "add" | "sub" | "mul" | "div" | "mod" | "pow";

interface MbnDispOpt {
    MbnP?: number,
    MbnS?: "." | ",",
    MbnT?: boolean,
    MbnF?: boolean,
}

interface MbnOpt extends MbnDispOpt {
    MbnE?: boolean | null,
    MbnL?: number,
    MbnO?: number
}

interface MbnProp {
    MbnV: string,
    MbnP: number,
    MbnS: "." | ",",
    MbnT: boolean,
    MbnE: boolean | null,
    MbnF: boolean,
    MbnL: number,
    MbnO: number
}

interface MbnErr {
    errorKey: string;
    errorValues: Record<string, string>;
    message: string;
}

interface MbnErrConstructor {
    new(errorKey: string, errorValues: Record<string, string>, message: string): MbnErr;

    translate(translation: ((key: string, values: Record<string, string>) => string | null | undefined) | null): void;

    prototype: MbnErr;
}

interface Mbn {
    set(b: MbnArg): Mbn;

    toString(): string;

    toJSON(): string;

    format(f?: boolean | MbnDispOpt): string;

    toNumber(): number;

    cmp(b: MbnArg, d?: MbnArg): -1 | 0 | 1;

    add(b: MbnArg, m?: boolean): Mbn;

    sub(b: MbnArg, m?: boolean): Mbn;

    mul(b: MbnArg, m?: boolean): Mbn;

    div(b: MbnArg, m?: boolean): Mbn;

    mod(b: MbnArg, m?: boolean): Mbn;

    split(ar?: MbnArg[] | MbnArg): Mbn[];

    isInt(): boolean;

    floor(m?: boolean): Mbn;

    round(m?: boolean): Mbn;

    abs(m?: boolean): Mbn;

    inva(m?: boolean): Mbn;

    invm(m?: boolean): Mbn;

    ceil(m?: boolean): Mbn;

    intp(m?: boolean): Mbn;

    eq(b: MbnArg, d?: MbnArg): boolean;

    min(b: MbnArg, m?: boolean): Mbn;

    max(b: MbnArg, m?: boolean): Mbn;

    sqrt(m?: boolean): Mbn;

    sgn(m?: boolean): Mbn;

    pow(b: MbnArg, m?: boolean): Mbn;

    fact(m?: boolean): Mbn;
}


interface MbnConstructor {
    (n?: MbnArg, v?: boolean | Partial<Record<string, MbnArg>>): Mbn;

    new(n?: MbnArg, v?: boolean | Partial<Record<string, MbnArg>>): Mbn;

    reduce(fn: MbnOneArgFn, arr: MbnArg[]): Mbn[];

    reduce(fn: MbnTwoArgFn, arr: MbnArg[]): Mbn;

    reduce(fn: MbnTwoArgFn, arr: MbnArg[], b: MbnArg | MbnArg[]): Mbn[];

    reduce(fn: MbnTwoArgFn, arr: MbnArg, b: MbnArg[]): Mbn[];

    def(n: string, v?: MbnArg): Mbn;

    def(n: null, v?: string): boolean;

    calc(exp: string, vars?: Partial<Record<string, MbnArg>>): Mbn;

    check(exp: string, omitOptional?: boolean): string[] | false;

    prop(): MbnProp;

    prototype: Mbn;
}

interface MbnConstructorParent extends MbnConstructor {
    extend(opt?: number | MbnOpt): MbnConstructor;

    MbnErr: MbnErrConstructor;
}

declare const Mbn: MbnConstructorParent;
export = Mbn;
