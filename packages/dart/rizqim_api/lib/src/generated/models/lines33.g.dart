// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines33.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines33 _$Lines33FromJson(Map<String, dynamic> json) => Lines33(
  uuid: json['uuid'] as String,
  kind: json['kind'] as String,
  name: json['name'] as String,
  unitPrice: json['unit_price'] as String,
  quantity: json['quantity'] as String,
  persons: (json['persons'] as num?)?.toInt(),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Lines33ToJson(Lines33 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'kind': instance.kind,
  'name': instance.name,
  'unit_price': instance.unitPrice,
  'quantity': instance.quantity,
  'persons': instance.persons,
  'amount': instance.amount,
};
