// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data409.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data409 _$Data409FromJson(Map<String, dynamic> json) => Data409(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data409ToJson(Data409 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
