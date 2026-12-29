// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data332.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data332 _$Data332FromJson(Map<String, dynamic> json) => Data332(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  from: json['from'] as String,
  to: json['to'] as String,
  purchases: (json['purchases'] as List<dynamic>)
      .map((e) => Purchases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data332ToJson(Data332 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'from': instance.from,
  'to': instance.to,
  'purchases': instance.purchases,
};
