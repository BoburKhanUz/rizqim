// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data454.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data454 _$Data454FromJson(Map<String, dynamic> json) => Data454(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket12.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data454ToJson(Data454 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
