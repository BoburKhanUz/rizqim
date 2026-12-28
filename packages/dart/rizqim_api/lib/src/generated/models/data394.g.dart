// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data394.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data394 _$Data394FromJson(Map<String, dynamic> json) => Data394(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data394ToJson(Data394 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
