// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data436.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data436 _$Data436FromJson(Map<String, dynamic> json) => Data436(
  requestId: json['request_id'] as String,
  claimed: json['claimed'] as bool,
  ticket: json['ticket'] == null
      ? null
      : Ticket10.fromJson(json['ticket'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data436ToJson(Data436 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'claimed': instance.claimed,
  'ticket': instance.ticket,
};
