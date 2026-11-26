import { Steps } from './ui';

export default function ProjectHeader({ project, current }) {
    return (
        <header className="mb-12">
            <p className="text-callout text-muted">{project.city}</p>
            <h1 className="mt-1 text-title font-semibold break-words">{project.business_name}</h1>
            <div className="mt-6">
                <Steps project={project} current={current} />
            </div>
        </header>
    );
}
