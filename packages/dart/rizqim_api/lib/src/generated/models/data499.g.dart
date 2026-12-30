// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data499.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data499 _$Data499FromJson(Map<String, dynamic> json) => Data499(
  received: json['received'] as String,
  paidOut: json['paid_out'] as String,
  prepaidUndelivered: json['prepaid_undelivered'] as String,
  outstanding: (json['outstanding'] as List<dynamic>)
      .map((e) => Outstanding2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data499ToJson(Data499 instance) => <String, dynamic>{
  'received': instance.received,
  'paid_out': instance.paidOut,
  'prepaid_undelivered': instance.prepaidUndelivered,
  'outstanding': instance.outstanding,
};
