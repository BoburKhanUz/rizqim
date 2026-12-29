// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data408.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data408 _$Data408FromJson(Map<String, dynamic> json) => Data408(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data408ToJson(Data408 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
