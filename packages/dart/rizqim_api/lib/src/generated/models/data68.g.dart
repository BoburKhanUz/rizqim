// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data68.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data68 _$Data68FromJson(Map<String, dynamic> json) => Data68(
  subscriptions: (json['subscriptions'] as List<dynamic>)
      .map((e) => Subscriptions2.fromJson(e as Map<String, dynamic>))
      .toList(),
  awayUntil: json['away_until'] as String?,
);

Map<String, dynamic> _$Data68ToJson(Data68 instance) => <String, dynamic>{
  'subscriptions': instance.subscriptions,
  'away_until': instance.awayUntil,
};
