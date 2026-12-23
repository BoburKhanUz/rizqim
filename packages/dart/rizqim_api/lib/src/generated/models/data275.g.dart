// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data275.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data275 _$Data275FromJson(Map<String, dynamic> json) => Data275(
  replayed: json['replayed'] as bool,
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data275ToJson(Data275 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
