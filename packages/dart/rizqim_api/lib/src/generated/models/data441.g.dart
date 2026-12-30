// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data441.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data441 _$Data441FromJson(Map<String, dynamic> json) => Data441(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket12.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data441ToJson(Data441 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
