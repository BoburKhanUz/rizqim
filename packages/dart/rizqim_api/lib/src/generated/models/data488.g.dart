// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data488.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data488 _$Data488FromJson(Map<String, dynamic> json) => Data488(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket12.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data488ToJson(Data488 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
