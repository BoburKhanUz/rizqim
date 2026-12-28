// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data313.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data313 _$Data313FromJson(Map<String, dynamic> json) => Data313(
  replayed: json['replayed'] as bool,
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data313ToJson(Data313 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
