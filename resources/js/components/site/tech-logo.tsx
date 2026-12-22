export function TechLogo({ name, logo }: { name: string; logo: string }) {
    return (
        <div className="flex h-full items-center gap-3 rounded-2xl border border-[#e2e8f0] bg-white px-5 py-4 transition hover:border-cyan-brand">
            <img
                src={`/images/tech/${logo}.svg`}
                alt=""
                className="size-7 object-contain"
            />
            <span className="text-[15px] font-medium">{name}</span>
        </div>
    );
}
