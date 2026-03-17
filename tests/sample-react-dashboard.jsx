import { useState, useEffect } from 'react';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer } from 'recharts';

const data = [
    { month: 'Jan', revenue: 4000, users: 240 },
    { month: 'Feb', revenue: 3000, users: 198 },
    { month: 'Mar', revenue: 5000, users: 300 },
    { month: 'Apr', revenue: 4500, users: 278 },
    { month: 'May', revenue: 6000, users: 389 },
    { month: 'Jun', revenue: 5500, users: 349 },
];

function StatCard({ label, value, change, positive }) {
    return (
        <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <p className="text-sm text-gray-500 mb-1">{label}</p>
            <p className="text-2xl font-bold text-gray-900">{value}</p>
            <p className={`text-sm mt-1 ${positive ? 'text-green-600' : 'text-red-600'}`}>
                {positive ? '+' : ''}{change}%
            </p>
        </div>
    );
}

export default function SalesDashboard() {
    const [metric, setMetric] = useState('revenue');
    const [animate, setAnimate] = useState(false);

    useEffect(() => {
        setAnimate(true);
    }, []);

    return (
        <div className={`max-w-4xl mx-auto p-6 transition-opacity duration-500 ${animate ? 'opacity-100' : 'opacity-0'}`}>
            <h2 className="text-2xl font-bold text-gray-900 mb-6">Sales Dashboard</h2>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
                <StatCard label="Total Revenue" value="$28,000" change={12.5} positive={true} />
                <StatCard label="Active Users" value="1,754" change={8.2} positive={true} />
                <StatCard label="Churn Rate" value="2.4%" change={-0.8} positive={false} />
            </div>

            <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <div className="flex items-center justify-between mb-4">
                    <h3 className="text-lg font-semibold text-gray-800">Monthly Overview</h3>
                    <div className="flex gap-2">
                        <button
                            onClick={() => setMetric('revenue')}
                            className={`px-3 py-1 rounded-lg text-sm font-medium transition-colors ${
                                metric === 'revenue'
                                    ? 'bg-blue-600 text-white'
                                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                            }`}
                        >
                            Revenue
                        </button>
                        <button
                            onClick={() => setMetric('users')}
                            className={`px-3 py-1 rounded-lg text-sm font-medium transition-colors ${
                                metric === 'users'
                                    ? 'bg-blue-600 text-white'
                                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                            }`}
                        >
                            Users
                        </button>
                    </div>
                </div>

                <ResponsiveContainer width="100%" height={300}>
                    <BarChart data={data}>
                        <CartesianGrid strokeDasharray="3 3" stroke="#f0f0f0" />
                        <XAxis dataKey="month" stroke="#94a3b8" />
                        <YAxis stroke="#94a3b8" />
                        <Tooltip />
                        <Bar dataKey={metric} fill="#2563eb" radius={[4, 4, 0, 0]} />
                    </BarChart>
                </ResponsiveContainer>
            </div>
        </div>
    );
}
