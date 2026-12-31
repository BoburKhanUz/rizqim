// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data456.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data456 _$Data456FromJson(Map<String, dynamic> json) => Data456(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket12.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data456ToJson(Data456 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
