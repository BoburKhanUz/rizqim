// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'complimentary.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Complimentary _$ComplimentaryFromJson(Map<String, dynamic> json) =>
    Complimentary(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$ComplimentaryToJson(Complimentary instance) =>
    <String, dynamic>{'count': instance.count, 'amount': instance.amount};
