// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data383.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data383 _$Data383FromJson(Map<String, dynamic> json) => Data383(
  replayed: json['replayed'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data383ToJson(Data383 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'receipt': instance.receipt,
};
