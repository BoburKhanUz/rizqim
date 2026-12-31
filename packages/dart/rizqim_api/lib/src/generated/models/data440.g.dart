// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data440.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data440 _$Data440FromJson(Map<String, dynamic> json) => Data440(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data440ToJson(Data440 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
