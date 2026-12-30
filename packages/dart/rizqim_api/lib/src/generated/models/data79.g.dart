// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data79.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data79 _$Data79FromJson(Map<String, dynamic> json) => Data79(
  subscriptions: (json['subscriptions'] as List<dynamic>)
      .map((e) => Subscriptions2.fromJson(e as Map<String, dynamic>))
      .toList(),
  awayUntil: json['away_until'] as String?,
);

Map<String, dynamic> _$Data79ToJson(Data79 instance) => <String, dynamic>{
  'subscriptions': instance.subscriptions,
  'away_until': instance.awayUntil,
};
