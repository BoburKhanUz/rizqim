// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data385.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data385 _$Data385FromJson(Map<String, dynamic> json) => Data385(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data385ToJson(Data385 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
