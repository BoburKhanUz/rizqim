// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data425.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data425 _$Data425FromJson(Map<String, dynamic> json) => Data425(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data425ToJson(Data425 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
