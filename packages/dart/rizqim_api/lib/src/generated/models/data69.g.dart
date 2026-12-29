// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data69.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data69 _$Data69FromJson(Map<String, dynamic> json) => Data69(
  subscriptions: (json['subscriptions'] as List<dynamic>)
      .map((e) => Subscriptions2.fromJson(e as Map<String, dynamic>))
      .toList(),
  awayUntil: json['away_until'] as String?,
);

Map<String, dynamic> _$Data69ToJson(Data69 instance) => <String, dynamic>{
  'subscriptions': instance.subscriptions,
  'away_until': instance.awayUntil,
};
