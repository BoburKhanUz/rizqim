// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data329.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data329 _$Data329FromJson(Map<String, dynamic> json) => Data329(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data329ToJson(Data329 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
