// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data325.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data325 _$Data325FromJson(Map<String, dynamic> json) => Data325(
  replayed: json['replayed'] as bool,
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data325ToJson(Data325 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
