// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data416.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data416 _$Data416FromJson(Map<String, dynamic> json) => Data416(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data416ToJson(Data416 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
