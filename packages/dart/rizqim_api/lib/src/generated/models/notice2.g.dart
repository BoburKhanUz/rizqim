// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'notice2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Notice2 _$Notice2FromJson(Map<String, dynamic> json) => Notice2(
  level: json['level'] as String,
  message: json['message'] as String,
  daysOverdue: (json['days_overdue'] as num).toInt(),
  lockAt: json['lock_at'] as String?,
  invoice: json['invoice'] == null
      ? null
      : Invoice.fromJson(json['invoice'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Notice2ToJson(Notice2 instance) => <String, dynamic>{
  'level': instance.level,
  'message': instance.message,
  'days_overdue': instance.daysOverdue,
  'lock_at': instance.lockAt,
  'invoice': instance.invoice,
};
