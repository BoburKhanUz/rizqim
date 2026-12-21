// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data33.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data33 _$Data33FromJson(Map<String, dynamic> json) => Data33(
  branchId: (json['branch_id'] as num).toInt(),
  modules: Modules.fromJson(json['modules'] as Map<String, dynamic>),
  plans: (json['plans'] as List<dynamic>)
      .map((e) => e as List<dynamic>)
      .toList(),
);

Map<String, dynamic> _$Data33ToJson(Data33 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'modules': instance.modules,
  'plans': instance.plans,
};
