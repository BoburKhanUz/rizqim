// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'unreceipted.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Unreceipted _$UnreceiptedFromJson(Map<String, dynamic> json) => Unreceipted(
  sales: Sales2.fromJson(json['sales'] as Map<String, dynamic>),
  refunds: Refunds8.fromJson(json['refunds'] as Map<String, dynamic>),
);

Map<String, dynamic> _$UnreceiptedToJson(Unreceipted instance) =>
    <String, dynamic>{'sales': instance.sales, 'refunds': instance.refunds};
