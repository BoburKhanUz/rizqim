// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data413.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data413 _$Data413FromJson(Map<String, dynamic> json) => Data413(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data413ToJson(Data413 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
