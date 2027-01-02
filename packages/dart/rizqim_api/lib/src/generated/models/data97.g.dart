// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data97.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data97 _$Data97FromJson(Map<String, dynamic> json) => Data97(
  subscriptions: (json['subscriptions'] as List<dynamic>)
      .map((e) => Subscriptions.fromJson(e as Map<String, dynamic>))
      .toList(),
  awayUntil: json['away_until'] as String?,
);

Map<String, dynamic> _$Data97ToJson(Data97 instance) => <String, dynamic>{
  'subscriptions': instance.subscriptions,
  'away_until': instance.awayUntil,
};
