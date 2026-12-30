// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data502.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data502 _$Data502FromJson(Map<String, dynamic> json) => Data502(
  received: json['received'] as String,
  paidOut: json['paid_out'] as String,
  prepaidUndelivered: json['prepaid_undelivered'] as String,
  outstanding: (json['outstanding'] as List<dynamic>)
      .map((e) => Outstanding2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data502ToJson(Data502 instance) => <String, dynamic>{
  'received': instance.received,
  'paid_out': instance.paidOut,
  'prepaid_undelivered': instance.prepaidUndelivered,
  'outstanding': instance.outstanding,
};
