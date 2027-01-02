// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data546.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data546 _$Data546FromJson(Map<String, dynamic> json) => Data546(
  received: json['received'] as String,
  paidOut: json['paid_out'] as String,
  prepaidUndelivered: json['prepaid_undelivered'] as String,
  outstanding: (json['outstanding'] as List<dynamic>)
      .map((e) => Outstanding2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data546ToJson(Data546 instance) => <String, dynamic>{
  'received': instance.received,
  'paid_out': instance.paidOut,
  'prepaid_undelivered': instance.prepaidUndelivered,
  'outstanding': instance.outstanding,
};
