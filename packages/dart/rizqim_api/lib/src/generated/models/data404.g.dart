// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data404.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data404 _$Data404FromJson(Map<String, dynamic> json) => Data404(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data404ToJson(Data404 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
