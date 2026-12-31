// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data441.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data441 _$Data441FromJson(Map<String, dynamic> json) => Data441(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data441ToJson(Data441 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
