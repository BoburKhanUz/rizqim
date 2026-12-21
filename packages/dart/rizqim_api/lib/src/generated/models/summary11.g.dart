// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary11 _$Summary11FromJson(Map<String, dynamic> json) => Summary11(
  total: json['total'] as String,
  paid: json['paid'] as String,
  outstanding: json['outstanding'] as String,
  overdue: json['overdue'] as bool,
  overdueAmount: json['overdue_amount'] as String,
  overdueCount: (json['overdue_count'] as num).toInt(),
  nextDue: json['next_due'] == null
      ? null
      : NextDue6.fromJson(json['next_due'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Summary11ToJson(Summary11 instance) => <String, dynamic>{
  'total': instance.total,
  'paid': instance.paid,
  'outstanding': instance.outstanding,
  'overdue': instance.overdue,
  'overdue_amount': instance.overdueAmount,
  'overdue_count': instance.overdueCount,
  'next_due': instance.nextDue,
};
