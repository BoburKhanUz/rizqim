// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'card.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Card _$CardFromJson(Map<String, dynamic> json) => Card(
  enabled: json['enabled'] as bool,
  ready: json['ready'] as bool,
  commissionerTin: json['commissioner_tin'] as String?,
  komitent: Komitent.fromJson(json['komitent'] as Map<String, dynamic>),
  local: Local.fromJson(json['local'] as Map<String, dynamic>),
  lastCheck: json['last_check'] == null
      ? null
      : LastCheck.fromJson(json['last_check'] as Map<String, dynamic>),
);

Map<String, dynamic> _$CardToJson(Card instance) => <String, dynamic>{
  'enabled': instance.enabled,
  'ready': instance.ready,
  'commissioner_tin': instance.commissionerTin,
  'komitent': instance.komitent,
  'local': instance.local,
  'last_check': instance.lastCheck,
};
