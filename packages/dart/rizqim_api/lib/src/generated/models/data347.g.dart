// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data347.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data347 _$Data347FromJson(Map<String, dynamic> json) => Data347(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  from: json['from'] as String,
  to: json['to'] as String,
  purchases: (json['purchases'] as List<dynamic>)
      .map((e) => Purchases.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data347ToJson(Data347 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'from': instance.from,
  'to': instance.to,
  'purchases': instance.purchases,
};
