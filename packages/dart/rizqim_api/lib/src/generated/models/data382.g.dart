// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data382.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data382 _$Data382FromJson(Map<String, dynamic> json) => Data382(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data382ToJson(Data382 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
