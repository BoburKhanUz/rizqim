// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data57.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data57 _$Data57FromJson(Map<String, dynamic> json) => Data57(
  subscriptions: (json['subscriptions'] as List<dynamic>)
      .map((e) => Subscriptions2.fromJson(e as Map<String, dynamic>))
      .toList(),
  awayUntil: json['away_until'] as String?,
);

Map<String, dynamic> _$Data57ToJson(Data57 instance) => <String, dynamic>{
  'subscriptions': instance.subscriptions,
  'away_until': instance.awayUntil,
};
