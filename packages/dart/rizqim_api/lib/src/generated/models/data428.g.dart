// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data428.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data428 _$Data428FromJson(Map<String, dynamic> json) => Data428(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data428ToJson(Data428 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
