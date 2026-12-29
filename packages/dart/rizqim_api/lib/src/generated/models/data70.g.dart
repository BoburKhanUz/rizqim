// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data70.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data70 _$Data70FromJson(Map<String, dynamic> json) => Data70(
  subscriptions: (json['subscriptions'] as List<dynamic>)
      .map((e) => Subscriptions2.fromJson(e as Map<String, dynamic>))
      .toList(),
  awayUntil: json['away_until'] as String?,
);

Map<String, dynamic> _$Data70ToJson(Data70 instance) => <String, dynamic>{
  'subscriptions': instance.subscriptions,
  'away_until': instance.awayUntil,
};
