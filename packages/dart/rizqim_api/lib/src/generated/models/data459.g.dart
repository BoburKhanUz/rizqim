// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data459.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data459 _$Data459FromJson(Map<String, dynamic> json) => Data459(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data459ToJson(Data459 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
